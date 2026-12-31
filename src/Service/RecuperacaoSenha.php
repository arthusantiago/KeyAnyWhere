<?php
declare(strict_types=1);

namespace App\Service;

use App\Log\Seguranca;
use App\Model\Entity\RecuperacaoSenha as LinkRecuperacao;
use App\Model\Entity\User;
use App\Model\Table\RecuperacoesSenhaPedidosTable;
use App\Model\Table\RecuperacoesSenhaTable;
use App\Model\Table\UsersTable;
use Cake\Core\Configure;
use Cake\Event\EventManager;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use Closure;
use Throwable;

/**
 * As regras da recuperação de senha: pedido, link e troca. O envio dos e-mails é do
 * EnviadorRecuperacaoSenhaInterface.
 */
class RecuperacaoSenha
{
    use LocatorAwareTrait;

    /**
     * Duração mínima (segundos) do atendimento de um pedido quando o servidor não consegue responder antes
     * de terminar (ver aposResposta()).
     */
    private const DURACAO_MINIMA = 4.0;

    /**
     * @param \App\Service\EnviadorRecuperacaoSenhaInterface $enviador
     */
    public function __construct(private EnviadorRecuperacaoSenhaInterface $enviador)
    {
    }

    /**
     * Se a instalação aceita pedidos: o envio funciona e a configuração inicial terminou.
     *
     * @return bool
     */
    public function disponivel(): bool
    {
        return $this->sistemaConfigurado() && $this->enviador->disponivel();
    }

    /**
     * Falso até o primeiro usuário ativar o segundo fator. Nesse intervalo não há recuperação: a etapa que
     * mostra o segredo do TOTP dele ainda está aberta, e quem continua a instalação é o dono do token de
     * configuração inicial, que não precisa da senha.
     *
     * @return bool
     */
    public function sistemaConfigurado(): bool
    {
        return !$this->fetchTable(UsersTable::class)->configInicialSistema();
    }

    /**
     * Atende um pedido de recuperação. Não devolve nada de propósito: quem chama responde sempre igual. O
     * que depende de a conta existir roda depois da resposta.
     *
     * @param mixed $email O que veio no formulário.
     * @param string $ip
     * @return void
     */
    public function pedir(mixed $email, string $ip): void
    {
        // strtolower, como o User::_setEmail(): a mesma regra da gravação.
        $email = is_string($email) ? strtolower(trim($email)) : '';
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        $permitido = $this->fetchTable(RecuperacoesSenhaPedidosTable::class)->registrar($ip, $email);

        $this->aposResposta(function () use ($email, $permitido): void {
            $users = $this->fetchTable(UsersTable::class);
            $identificacao = $users->identificacaoDoLogin($email);
            if (!$permitido) {
                Seguranca::registrar(
                    'warning',
                    Seguranca::RECUPERACAO_SENHA_LIMITE,
                    'Pedido de recuperação de senha recusado pelo limite por conta ou por IP',
                    $identificacao,
                );

                return;
            }

            Seguranca::registrar(
                'notice',
                Seguranca::RECUPERACAO_SENHA_PEDIDA,
                'Pedido de recuperação de senha',
                $identificacao,
            );
            if ($identificacao['conta_id'] !== null) {
                $user = $users->get($identificacao['conta_id']);
                $this->conferirEnvio($this->enviador->enviarRecuperacao($user), $user);
            }
        }, $this->duracaoMinima());
    }

    /**
     * O hash do token do link, para guardar na sessão no primeiro acesso; nulo se o link não vale.
     *
     * @param string $token
     * @return string|null
     */
    public function abrirLink(string $token): ?string
    {
        return $this->fetchTable(RecuperacoesSenhaTable::class)->validarToken($token)?->token_hash;
    }

    /**
     * Se o link aberto (o hash guardado na sessão) ainda vale.
     *
     * @param mixed $hash
     * @return bool
     */
    public function linkValido(mixed $hash): bool
    {
        return is_string($hash)
            && $this->fetchTable(RecuperacoesSenhaTable::class)->validarHash($hash) instanceof LinkRecuperacao;
    }

    /**
     * Troca a senha: consome o link, cancela os outros, encerra as sessões e avisa a pessoa. Não mexe no
     * segundo fator, que o login continua exigindo.
     *
     * @param string $hash O hash do token.
     * @param string $senha
     * @return \App\Model\Entity\User|null Nulo se o link não vale mais; com erros (hasErrors()) se a senha
     *   foi recusada, e aí o link continua valendo.
     */
    public function redefinir(string $hash, string $senha): ?User
    {
        $users = $this->fetchTable(UsersTable::class);
        $user = null;

        $trocou = $users->getConnection()->transactional(function () use ($users, $hash, $senha, &$user): bool {
            $links = $this->fetchTable(RecuperacoesSenhaTable::class);
            $link = $links->validarHash($hash);
            if ($link === null) {
                return false;
            }

            // Travado: dois links da mesma conta usados ao mesmo tempo passam um de cada vez.
            $travado = $users->find()->where(['id' => $link->user_id])->epilog('FOR UPDATE')->firstOrFail();
            $alterado = $users->patchEntity(
                $travado,
                ['password' => $senha],
                ['fields' => ['password'], 'validate' => 'novaSenha'],
            );
            if ($alterado->hasErrors()) {
                $user = $alterado;

                return false;
            }
            if (!$links->consumir($hash)) {
                return false;
            }

            $user = $alterado;
            // O afterSave da UsersTable cancela os outros links.
            if (!$users->save($alterado)) {
                return false;
            }
            $users->Sessions->deleteAll(['user_id' => $alterado->id]);

            return true;
        });

        if ($trocou && $user instanceof User) {
            $this->avisarTroca($user);
        }

        return $user;
    }

    /**
     * Avisa a pessoa, depois da resposta, de que a senha dela foi trocada. Vale para qualquer troca: pelo
     * link, em "Minha conta" ou pelo administrador. Sem envio configurado, não faz nada.
     *
     * @param \App\Model\Entity\User $user Com a senha nova já gravada.
     * @return void
     */
    public function avisarSenhaAlterada(User $user): void
    {
        if (!$this->disponivel()) {
            return;
        }

        $this->aposResposta(function () use ($user): void {
            $this->conferirEnvio($this->enviador->avisarSenhaAlterada($user), $user);
        });
    }

    /**
     * @param \App\Model\Entity\User $user
     * @return void
     */
    private function avisarTroca(User $user): void
    {
        Seguranca::registrar(
            'notice',
            Seguranca::SENHA_REDEFINIDA,
            'Senha trocada pela recuperação de senha',
            ['conta_id' => $user->id],
        );
        $this->avisarSenhaAlterada($user);
    }

    /**
     * @param bool $enviado
     * @param \App\Model\Entity\User $user
     * @return void
     */
    private function conferirEnvio(bool $enviado, User $user): void
    {
        if (!$enviado) {
            Log::error('O e-mail da recuperação de senha não foi enviado', ['usuario_id' => $user->id]);
        }
    }

    /**
     * Roda a tarefa depois de a resposta sair (`Server.terminate`): o envio, que só acontece quando a conta
     * existe, não aparece no tempo da resposta.
     *
     * Isso depende do PHP-FPM. Nos outros modos (ex.: mod_php), a requisição só termina depois da tarefa;
     * para o tempo não revelar a conta, ela dura no mínimo `$duracaoMinima`.
     *
     * @param \Closure $tarefa
     * @param float $duracaoMinima Em segundos.
     * @return void
     */
    private function aposResposta(Closure $tarefa, float $duracaoMinima = 0.0): void
    {
        EventManager::instance()->on('Server.terminate', function () use ($tarefa, $duracaoMinima): void {
            $inicio = microtime(true);
            try {
                $tarefa();
            } catch (Throwable $erro) {
                // Só a classe: a mensagem de um erro de SMTP pode trazer o e-mail da pessoa.
                Log::error('Falha na recuperação de senha, depois da resposta', ['erro' => $erro::class]);
            }

            $falta = $duracaoMinima - (microtime(true) - $inicio);
            if ($falta > 0) {
                usleep((int)($falta * 1_000_000));
            }
        });
    }

    /**
     * @return float
     */
    private function duracaoMinima(): float
    {
        $padrao = function_exists('fastcgi_finish_request') ? 0.0 : self::DURACAO_MINIMA;

        return (float)Configure::read('Kaw.RecuperacaoSenha.duracaoMinima', $padrao);
    }
}
