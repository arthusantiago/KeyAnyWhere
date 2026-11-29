<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use function Cake\Core\env;

/**
 * Implementação padrão: a configuração inicial (criação do primeiro usuário root e do seu 2FA) só abre
 * para quem tem o token de configuração inicial da instalação — sem ele, quem chegasse primeiro numa
 * instalação recém-feita viraria root.
 *
 * O token vem de `ConfigInicial.token` (Configure) ou, sem essa chave, da variável de ambiente
 * `CONFIG_INICIAL_TOKEN`, com no mínimo TAMANHO_MINIMO caracteres; sem token (ou com um curto) as duas
 * etapas são recusadas. O operador abre `/users/config-inicial?token=<token>` uma vez: o token conferido
 * vai para a sessão (só o hash) e libera as duas etapas, inclusive a do 2FA, que mostra o segredo TOTP.
 */
class AutorizadorConfigInicialToken implements AutorizadorConfigInicialInterface
{
    public const TAMANHO_MINIMO = 32;

    public const PARAMETRO = 'token';

    public const SESSAO = 'Kaw.ConfigInicial.tokenHash';

    /**
     * @param \Cake\Http\ServerRequest $request
     * @return bool
     */
    public function autoriza(ServerRequest $request): bool
    {
        $esperado = self::tokenConfigurado();
        if ($esperado === null) {
            return false;
        }
        $hashEsperado = hash('sha256', $esperado);
        $session = $request->getSession();

        $daSessao = $session->read(self::SESSAO);
        if (is_string($daSessao) && hash_equals($hashEsperado, $daSessao)) {
            return true;
        }

        $informado = $request->getQuery(self::PARAMETRO);
        if (!is_string($informado) || !hash_equals($esperado, $informado)) {
            return false;
        }

        // Sessão nova ao subir de privilégio (evita fixação de sessão).
        $session->renew();
        $session->write(self::SESSAO, $hashEsperado);

        return true;
    }

    /**
     * O token da instalação, ou nulo quando não há um aceitável.
     *
     * @return string|null
     */
    public static function tokenConfigurado(): ?string
    {
        $token = Configure::check('ConfigInicial.token')
            ? Configure::read('ConfigInicial.token')
            : env('CONFIG_INICIAL_TOKEN');

        if (!is_string($token) || strlen(trim($token)) < self::TAMANHO_MINIMO) {
            return null;
        }

        return trim($token);
    }
}
