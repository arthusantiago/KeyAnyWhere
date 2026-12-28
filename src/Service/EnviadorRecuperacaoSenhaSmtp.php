<?php
declare(strict_types=1);

namespace App\Service;

use App\Mailer\RecuperacaoSenhaMailer;
use App\Model\Entity\User;
use App\Model\Table\RecuperacoesSenhaTable;
use Cake\Core\Configure;
use Cake\Mailer\Mailer;
use Cake\Mailer\Transport\SmtpTransport;
use Cake\Mailer\TransportFactory;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;

/**
 * Implementação padrão: envia pelo perfil de e-mail `default` do config/app.php (SMTP, variáveis
 * EMAIL_TRANSPORT_DEFAULT_* e EMAIL_DEFAULT_FROM).
 *
 * O endereço do link vem só da configuração (APP_FULL_BASE_URL). Sem ela, o CakePHP deduz o endereço do
 * cabeçalho `Host`, que é escolhido por quem faz a requisição: um pedido com o `Host` forjado mandaria à
 * vítima um link verdadeiro apontando para o site do atacante, que receberia o token no clique.
 */
class EnviadorRecuperacaoSenhaSmtp implements EnviadorRecuperacaoSenhaInterface
{
    use LocatorAwareTrait;

    /**
     * @return bool
     */
    public function disponivel(): bool
    {
        return $this->urlBase() !== null && $this->emailConfigurado();
    }

    /**
     * @param \App\Model\Entity\User $user
     * @return bool
     */
    public function enviarRecuperacao(User $user): bool
    {
        $urlBase = $this->urlBase();
        if ($urlBase === null) {
            return false;
        }

        $token = $this->fetchTable(RecuperacoesSenhaTable::class)->criarToken($user);
        if ($token === null) {
            return false;
        }

        $link = $urlBase . Router::url('/users/redefinir-senha/' . $token);
        (new RecuperacaoSenhaMailer())->send('recuperacao', [$user, $link]);

        return true;
    }

    /**
     * @param \App\Model\Entity\User $user
     * @return bool
     */
    public function avisarSenhaAlterada(User $user): bool
    {
        if (!$this->emailConfigurado()) {
            return false;
        }

        (new RecuperacaoSenhaMailer())->send('senhaAlterada', [$user]);

        return true;
    }

    /**
     * O endereço configurado da instalação, sem a barra final; nulo sem um aceitável. Só `https`: num
     * link `http` o token viajaria aberto. O `http` vale com o `debug` ligado (desenvolvimento).
     *
     * @return string|null
     */
    private function urlBase(): ?string
    {
        // Não é o App.fullBaseUrl: o config/bootstrap.php o preenche com o cabeçalho Host quando ele falta.
        $url = Configure::read('App.fullBaseUrlConfigurada');
        if (!is_string($url)) {
            return null;
        }

        $esquemas = Configure::read('debug') ? 'https?' : 'https';
        if (preg_match('#^' . $esquemas . '://[^/?\#\s@]+/?$#Di', $url) !== 1) {
            return null;
        }

        return rtrim($url, '/');
    }

    /**
     * @return bool
     */
    private function emailConfigurado(): bool
    {
        $perfil = Mailer::getConfig('default');
        // `you@localhost` é o valor do config/app.php sem o EMAIL_DEFAULT_FROM.
        if (!is_array($perfil) || in_array($perfil['from'] ?? null, [null, '', 'you@localhost'], true)) {
            return false;
        }

        $transporte = TransportFactory::getConfig((string)($perfil['transport'] ?? 'default'));
        if (!is_array($transporte)) {
            return false;
        }

        // Outro transporte (ex.: o `sendmail`, escolhido no config/app_local.php) não tem host.
        $classe = $transporte['className'] ?? null;

        return !in_array($classe, [SmtpTransport::class, 'Smtp'], true) || !empty($transporte['host']);
    }
}
