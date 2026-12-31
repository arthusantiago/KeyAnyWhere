<?php
declare(strict_types=1);

namespace App\Service;

use App\Log\Seguranca;
use App\Model\Entity\User;
use App\Model\Table\LinksRecuperacaoAdministradorTable;
use App\Model\Table\UsersTable;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use function Cake\I18n\__;

/**
 * Devolve o acesso a um administrador que perdeu o segundo fator: gera e cancela o link que ele abre
 * (RecuperacaoAdministradorLink). Só para quem opera o servidor; nenhuma tela chama esta classe.
 *
 * Os métodos podem rodar dentro de uma transação de quem chama. Uma exceção daqui desfaz essa transação
 * inteira: não a trate dentro dela.
 */
class RecuperacaoAdministrador
{
    use LocatorAwareTrait;

    public const VALIDADE_SEGUNDOS = 3600;

    /** A ação dos saves do usuário na trilha de auditoria. */
    public const AUDITORIA = 'recuperacao_administrador';

    /**
     * @param string|null $email Nulo: o administrador, se houver um só.
     * @return \App\Model\Entity\User
     * @throws \App\Service\RecuperacaoAdministradorException
     */
    public function administrador(?string $email = null): User
    {
        if ($this->users()->configInicialSistema()) {
            throw new RecuperacaoAdministradorException(
                __('A configuração inicial ainda não terminou. Termine-a pela tela, com o token da instalação.'),
            );
        }

        return $email === null ? $this->administradorUnico() : $this->administradorDoEmail($email);
    }

    /**
     * Gera o link, que vale uma vez. O anterior deixa de valer.
     *
     * @param \App\Model\Entity\User $administrador
     * @param string|null $emailNovo Troca o e-mail dele antes.
     * @param bool $permiteNovaSenha Se o link permite criar outra senha. Sem isso, ele pede a atual, e quem só
     *   tem o link não entra.
     * @param int $validadeSegundos
     * @return \App\Service\LinkAdministradorGerado
     * @throws \App\Service\RecuperacaoAdministradorException
     */
    public function gerarLink(
        User $administrador,
        ?string $emailNovo = null,
        bool $permiteNovaSenha = false,
        int $validadeSegundos = self::VALIDADE_SEGUNDOS,
    ): LinkAdministradorGerado {
        $conexao = $this->links()->getConnection();
        $gerado = $conexao->transactional(function () use (
            $administrador,
            $emailNovo,
            $permiteNovaSenha,
            $validadeSegundos,
        ): LinkAdministradorGerado {
            $travado = $this->travar($administrador);
            if ($emailNovo !== null) {
                $this->trocarEmail($travado, $emailNovo);
            }
            $expira = DateTime::now()->addSeconds($validadeSegundos);

            return new LinkAdministradorGerado(
                $travado,
                $this->links()->criarToken($travado, $permiteNovaSenha, $expira),
                $expira,
            );
        });

        // Só depois do commit, que pode ser o de quem chamou.
        $conexao->afterCommit(function () use ($administrador, $emailNovo, $permiteNovaSenha): void {
            Seguranca::registrar(
                'warning',
                Seguranca::RECUPERACAO_ADMINISTRADOR_LINK,
                'Link gerado no servidor para recuperar o acesso de um administrador',
                [
                    'conta_id' => $administrador->id,
                    'email_trocado' => $emailNovo !== null,
                    'permite_nova_senha' => $permiteNovaSenha,
                ],
            );
        });

        return $gerado;
    }

    /**
     * Cancela o link em aberto. Não desfaz a troca do e-mail.
     *
     * @param \App\Model\Entity\User $administrador
     * @return bool Falso se não havia link.
     * @throws \App\Service\RecuperacaoAdministradorException
     */
    public function cancelar(User $administrador): bool
    {
        // Inteiro, e não booleano: um `false` devolvido aqui desfaria também a transação de quem chama.
        return $this->links()->getConnection()->transactional(
            fn(): int => (int)$this->links()->encerrar($this->travar($administrador)->id, 'cancelamento'),
        ) === 1;
    }

    /**
     * Confere se o e-mail pode passar a ser o do administrador. O gerarLink() confere de novo, na hora de
     * trocar.
     *
     * @param \App\Model\Entity\User $administrador
     * @param string $email
     * @return void
     * @throws \App\Service\RecuperacaoAdministradorException
     */
    public function conferirEmailNovo(User $administrador, string $email): void
    {
        $email = $this->normalizar($email);
        if ($email === $administrador->email) {
            throw new RecuperacaoAdministradorException(__('O e-mail novo é igual ao atual do administrador.'));
        }

        // As regras do cadastro do usuário (formato, tamanho, conteúdo malicioso).
        $validado = $this->users()->newEntity(['email' => $email], ['fields' => ['email']]);
        if ($validado->getError('email') !== []) {
            throw new RecuperacaoAdministradorException(__('O e-mail novo não é válido.'));
        }
        if ($this->users()->exists(['email' => $email])) {
            throw new RecuperacaoAdministradorException(__('O e-mail novo já é de outro usuário.'));
        }
    }

    /**
     * @return \App\Model\Entity\User
     */
    private function administradorUnico(): User
    {
        $administradores = $this->users()->find()->where(['root' => true])->limit(2)->all()->toList();
        if (count($administradores) > 1) {
            throw new RecuperacaoAdministradorException(__('Há mais de um administrador. Informe o e-mail dele.'));
        }

        $administrador = $administradores[0] ?? null;

        return $administrador instanceof User
            ? $administrador
            : throw new RecuperacaoAdministradorException(__('Não há um administrador.'));
    }

    /**
     * @param string $email
     * @return \App\Model\Entity\User
     */
    private function administradorDoEmail(string $email): User
    {
        $user = $this->users()->find()->where(['email' => $this->normalizar($email)])->first();
        if (!$user instanceof User) {
            throw new RecuperacaoAdministradorException(__('Não há um usuário com esse e-mail.'));
        }
        if (!$user->root) {
            throw new RecuperacaoAdministradorException(
                __('Esse usuário não é administrador. Quem cadastra o segundo fator dele de novo é um '
                . 'administrador, na tela Usuários.'),
            );
        }

        return $user;
    }

    /**
     * Relê o administrador com a linha travada até o fim da transação: gerar, cancelar e usar o link passam um
     * de cada vez.
     *
     * @param \App\Model\Entity\User $administrador
     * @return \App\Model\Entity\User
     */
    private function travar(User $administrador): User
    {
        $travado = $this->users()->find()
            ->where(['id' => $administrador->id, 'root' => true])
            ->epilog('FOR UPDATE')
            ->first();

        return $travado instanceof User
            ? $travado
            : throw new RecuperacaoAdministradorException(__('Esse usuário não é mais um administrador.'));
    }

    /**
     * @param \App\Model\Entity\User $administrador
     * @param string $email
     * @return void
     */
    private function trocarEmail(User $administrador, string $email): void
    {
        $this->conferirEmailNovo($administrador, $email);
        $administrador->email = $this->normalizar($email);
        $gravado = $this->users()->save($administrador, ['atomic' => false, 'auditoria_acao' => self::AUDITORIA]);
        if ($gravado === false) {
            throw new RecuperacaoAdministradorException(__('O e-mail do administrador não pôde ser trocado.'));
        }
    }

    /**
     * @param string $email
     * @return string Como o User::_setEmail() grava.
     */
    private function normalizar(string $email): string
    {
        return strtolower(trim($email));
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
}
