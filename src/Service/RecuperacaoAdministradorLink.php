<?php
declare(strict_types=1);

namespace App\Service;

use App\Criptografia\Criptografia;
use App\Log\Seguranca;
use App\Model\Entity\LinkRecuperacaoAdministrador;
use App\Model\Entity\User;
use App\Model\Table\LinksRecuperacaoAdministradorTable;
use App\Model\Table\LoginTentativasTable;
use App\Model\Table\UsersTable;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Event\Event;
use Cake\Event\EventManager;
use Cake\ORM\Locator\LocatorAwareTrait;
use SensitiveParameter;

/**
 * O link da recuperação do administrador (gerado pelo RecuperacaoAdministrador), aberto por ele: recebe a
 * senha, a atual ou uma nova conforme o link, e grava o segundo fator do celular novo.
 *
 * Entre a senha e o código, o que foi conferido fica na sessão (ver conferido()). Nada muda no usuário até o
 * concluir().
 */
class RecuperacaoAdministradorLink
{
    use LocatorAwareTrait;

    /**
     * O endereço do link, seguido de `/<token>`.
     */
    public const CAMINHO = '/users/recuperar-administrador';

    /**
     * Disparado no EventManager global quando o acesso é recuperado, com o usuário em `user`. Roda dentro da
     * transação: uma exceção de quem escuta desfaz a recuperação. Para só avisar alguém, prefira o evento de
     * segurança `administrador_recuperado`.
     */
    public const EVENTO_CONCLUIDA = 'Kaw.RecuperacaoAdministrador.concluida';

    /** Resultados do concluir(). */
    public const CONCLUIDO = 'concluido';
    public const CODIGO_RECUSADO = 'codigo_recusado';
    public const NAO_VALE_MAIS = 'nao_vale_mais';

    /**
     * @param \App\Service\RecuperacaoSenha $recuperacaoSenha Para avisar da senha trocada.
     */
    public function __construct(private RecuperacaoSenha $recuperacaoSenha)
    {
    }

    /**
     * O link, com o usuário, se ele vale. Não o consome.
     *
     * @param string $hash O hash do token (LinksRecuperacaoAdministradorTable::hash()).
     * @return \App\Model\Entity\LinkRecuperacaoAdministrador|null
     */
    public function abrir(string $hash): ?LinkRecuperacaoAdministrador
    {
        return $this->users()->configInicialSistema() ? null : $this->links()->validarHash($hash);
    }

    /**
     * Confere a senha atual, no mesmo limite de tentativas do login.
     *
     * @param \App\Model\Entity\User $administrador
     * @param string $senha
     * @param string $ip
     * @return array{marca: string, segredo: string, senhaNova: string}|null Nulo se foi recusada; senão, ver
     *   conferido().
     */
    public function conferirSenhaAtual(User $administrador, #[SensitiveParameter] string $senha, string $ip): ?array
    {
        // Sem a senha: não é um palpite, e não conta.
        if ($senha === '') {
            return null;
        }

        $tentativas = $this->tentativas();
        if (!$tentativas->registrarSenha($ip, $administrador->email)) {
            $this->registrarRecusa(
                'warning',
                Seguranca::LOGIN_BLOQUEADO,
                'Recuperação do administrador: senha recusada pelo limite de tentativas',
                $administrador,
            );

            return null;
        }
        if (!(new DefaultPasswordHasher())->check($senha, $administrador->password)) {
            $this->registrarRecusa(
                'notice',
                Seguranca::LOGIN_CREDENCIAL_INVALIDA,
                'Recuperação do administrador: senha errada',
                $administrador,
            );

            return null;
        }
        $tentativas->liberarSenha($administrador->email, $ip);

        return $this->conferido($administrador, '');
    }

    /**
     * Confere uma senha nova com as regras do cadastro. Ela só é gravada no concluir().
     *
     * @param \App\Model\Entity\User $administrador
     * @param string $senha
     * @return \App\Model\Entity\User|array{marca: string, segredo: string, senhaNova: string} O usuário, com os
     *   erros, se foi recusada; senão, ver conferido().
     */
    public function conferirSenhaNova(User $administrador, #[SensitiveParameter] string $senha): array|User
    {
        $validado = $this->users()->newEntity(
            ['password' => $senha],
            ['fields' => ['password'], 'validate' => 'novaSenha'],
        );

        return $validado->hasErrors() ? $validado : $this->conferido($administrador, $validado->password);
    }

    /**
     * @param \App\Model\Entity\User $administrador
     * @param string $segredoCifrado
     * @return \App\Model\Entity\User Uma cópia com o segredo novo, para montar o QR Code.
     */
    public function comSegredo(User $administrador, string $segredoCifrado): User
    {
        $copia = clone $administrador;
        $copia->tfa_secret = Criptografia::descriptografar($segredoCifrado);

        return $copia;
    }

    /**
     * Se a senha do administrador ainda é a de quando a etapa da senha foi concluída: trocá-la no meio do
     * caminho obriga a passar por essa etapa de novo.
     *
     * @param \App\Model\Entity\User $administrador
     * @param string $marca
     * @return bool
     */
    public function marcaVale(User $administrador, string $marca): bool
    {
        return hash_equals($this->marcaDaSenha($administrador), $marca);
    }

    /**
     * Com o código certo do celular novo, grava o segredo (e a senha nova, se for o caso), gasta o link e o
     * código e encerra as sessões do administrador. Sem ele, nada muda.
     *
     * @param string $hash O hash do token.
     * @param array{marca: string, segredo: string, senhaNova: string} $conferido
     * @param string $codigo
     * @param string $ip
     * @return string Uma das constantes de resultado.
     */
    public function concluir(
        string $hash,
        #[SensitiveParameter]
        array $conferido,
        #[SensitiveParameter]
        string $codigo,
        string $ip,
    ): string {
        $administrador = $this->abrir($hash)?->user;
        if ($administrador === null) {
            return self::NAO_VALE_MAIS;
        }

        $codigo = (string)preg_replace('/\s+/', '', $codigo);
        // O que não tem o formato de um código não é um palpite, e não conta.
        if (preg_match('/^\d{6}$/D', $codigo) !== 1) {
            return self::CODIGO_RECUSADO;
        }
        if (!$this->tentativas()->registrarCodigo($ip, $administrador->id)) {
            $this->registrarRecusa(
                'error',
                Seguranca::LOGIN_2FA_BLOQUEADO,
                'Recuperação do administrador: muitos códigos errados do celular novo',
                $administrador,
            );

            return self::CODIGO_RECUSADO;
        }

        $resultado = $this->links()->getConnection()->transactional(
            fn(): string => $this->gravar($administrador->id, $hash, $conferido, $codigo),
        );
        if ($resultado === self::CODIGO_RECUSADO) {
            $this->registrarRecusa(
                'notice',
                Seguranca::LOGIN_2FA_INVALIDO,
                'Recuperação do administrador: código errado do celular novo',
                $administrador,
            );
        }
        if ($resultado === self::CONCLUIDO) {
            $this->avisarConclusao($administrador, $conferido['senhaNova'] !== '', $ip);
        }

        return $resultado;
    }

    /**
     * Relê tudo com o administrador travado: dois envios ao mesmo tempo, ou um link novo gerado no meio, passam
     * um de cada vez.
     *
     * @param int $userId
     * @param string $hash
     * @param array{marca: string, segredo: string, senhaNova: string} $conferido
     * @param string $codigo
     * @return string
     */
    private function gravar(
        int $userId,
        string $hash,
        #[SensitiveParameter]
        array $conferido,
        #[SensitiveParameter]
        string $codigo,
    ): string {
        $administrador = $this->users()->find()->where(['id' => $userId])->epilog('FOR UPDATE')->first();
        $link = $this->abrir($hash);
        if (
            !$administrador instanceof User
            || $link === null
            || !$this->marcaVale($administrador, $conferido['marca'])
            // Quem manda é o link: a senha só muda se ele permite, e aí ela é obrigatória.
            || $link->permite_nova_senha !== ($conferido['senhaNova'] !== '')
        ) {
            return self::NAO_VALE_MAIS;
        }

        $administrador->tfa_secret = Criptografia::descriptografar($conferido['segredo']);
        $passo = $administrador->passoDoCodigo2fa($codigo);
        if ($passo === null || !$this->users()->gastarCodigo2fa($userId, $passo)) {
            return self::CODIGO_RECUSADO;
        }
        if ($link->permite_nova_senha) {
            // Já é o hash: o mutator faria o hash dele.
            $administrador->set(
                'password',
                Criptografia::descriptografar($conferido['senhaNova']),
                ['setter' => false],
            );
        }

        $this->users()->saveOrFail($administrador, [
            'atomic' => false,
            'auditoria_acao' => RecuperacaoAdministrador::AUDITORIA,
        ]);
        $this->links()->encerrar($userId, 'conclusao');
        $this->users()->Sessions->deleteAll(['user_id' => $userId]);
        EventManager::instance()->dispatch(new Event(self::EVENTO_CONCLUIDA, $this, ['user' => $administrador]));

        return self::CONCLUIDO;
    }

    /**
     * @param \App\Model\Entity\User $administrador
     * @param bool $trocouSenha
     * @param string $ip
     * @return void
     */
    private function avisarConclusao(User $administrador, bool $trocouSenha, string $ip): void
    {
        $this->tentativas()->liberarCodigo($administrador->id, $ip);
        Seguranca::registrar(
            'alert',
            Seguranca::ADMINISTRADOR_RECUPERADO,
            'Um administrador recuperou o acesso com um segundo fator novo',
            ['conta_id' => $administrador->id, 'senha_trocada' => $trocouSenha],
        );
        if ($trocouSenha) {
            $this->recuperacaoSenha->avisarSenhaAlterada($administrador);
        }
    }

    /**
     * O que a sessão guarda depois da senha: a marca da senha atual, o segredo novo do 2FA e o hash da senha
     * nova (vazio se ela não muda), os dois cifrados. Nunca a senha em si.
     *
     * @param \App\Model\Entity\User $administrador
     * @param string $hashSenhaNova
     * @return array{marca: string, segredo: string, senhaNova: string}
     */
    private function conferido(User $administrador, #[SensitiveParameter] string $hashSenhaNova): array
    {
        return [
            'marca' => $this->marcaDaSenha($administrador),
            'segredo' => Criptografia::criptografar($administrador->geraSecret2FA()),
            'senhaNova' => $hashSenhaNova === '' ? '' : Criptografia::criptografar($hashSenhaNova),
        ];
    }

    /**
     * @param \App\Model\Entity\User $administrador
     * @return string
     */
    private function marcaDaSenha(User $administrador): string
    {
        return hash('sha256', $administrador->password);
    }

    /**
     * @param string $nivel
     * @param string $evento
     * @param string $descricao
     * @param \App\Model\Entity\User $administrador
     * @return void
     */
    private function registrarRecusa(string $nivel, string $evento, string $descricao, User $administrador): void
    {
        Seguranca::registrar(
            $nivel,
            $evento,
            $descricao,
            $this->users()->identificacaoDoLogin($administrador->email),
        );
    }

    /**
     * @return \App\Model\Table\UsersTable
     */
    private function users(): UsersTable
    {
        return $this->fetchTable(UsersTable::class);
    }

    /**
     * @return \App\Model\Table\LinksRecuperacaoAdministradorTable
     */
    private function links(): LinksRecuperacaoAdministradorTable
    {
        return $this->fetchTable(LinksRecuperacaoAdministradorTable::class);
    }

    /**
     * @return \App\Model\Table\LoginTentativasTable
     */
    private function tentativas(): LoginTentativasTable
    {
        return $this->fetchTable(LoginTentativasTable::class);
    }
}
