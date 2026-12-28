<?php
declare(strict_types=1);

namespace App\Service;

use App\Mailer\RecuperacaoSenhaMailer;
use App\Model\Entity\User;
use App\Model\Table\RecuperacoesSenhaTable;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Log\Log;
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
        if ($urlBase === null || !$this->emailConfigurado()) {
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
        if (!in_array($transporte['className'] ?? null, [SmtpTransport::class, 'Smtp'], true)) {
            return true;
        }

        return !empty($transporte['host']) && $this->smtpProtegido($transporte);
    }

    /**
     * O link de recuperação e a senha do SMTP não podem viajar abertos: exige SSL/TLS implícito (prefixo no
     * host) ou STARTTLS. Sem criptografia, só um servidor na própria máquina, que não passa pela rede.
     *
     * @param array<string, mixed> $transporte
     * @return bool
     */
    private function smtpProtegido(array $transporte): bool
    {
        $host = (string)$transporte['host'];
        $local = '(tcp://)?(localhost|127(\.\d{1,3}){3}|\[::1\])';
        if (!empty($transporte['tls']) || preg_match('#^((ssl|tls)://.+|' . $local . ')$#Di', $host) === 1) {
            return true;
        }

        // O login consulta isto a cada abertura: um aviso por dia basta.
        if (Cache::add('smtp_sem_criptografia_' . date('Ymd'), true)) {
            Log::warning(
                'Recuperação de senha desligada: SMTP sem criptografia. Use ssl:// no host (porta 465) ou '
                . 'EMAIL_TRANSPORT_DEFAULT_TLS="true" (porta 587).',
            );
        }

        return false;
    }
}
