<?php
declare(strict_types=1);

namespace App\Configuracao;

use Cake\Core\Configure;

/**
 * O endereço da instalação usado nos links que levam um token.
 *
 * Só vale o que veio da configuração (APP_FULL_BASE_URL) ou de quem opera o servidor. O `App.fullBaseUrl` não
 * serve: sem configuração, ele recebe o cabeçalho `Host`, que é escolhido por quem faz a requisição.
 */
final class EnderecoBase
{
    /**
     * @return string|null Sem a barra final; nulo sem um aceitável.
     */
    public static function configurado(): ?string
    {
        return self::validar(Configure::read('App.fullBaseUrlConfigurada'));
    }

    /**
     * Só `https`: num link `http` o token viajaria aberto. O `http` vale com o `debug` ligado
     * (desenvolvimento).
     *
     * @param mixed $url
     * @return string|null Sem a barra final; nulo se não é aceitável.
     */
    public static function validar(mixed $url): ?string
    {
        $esquemas = Configure::read('debug') ? 'https?' : 'https';
        if (!is_string($url) || preg_match('#^' . $esquemas . '://[^/?\#\s@]+/?$#Di', $url) !== 1) {
            return null;
        }

        return rtrim($url, '/');
    }
}
