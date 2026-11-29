<?php
declare(strict_types=1);

namespace App\Criptografia;

use RuntimeException;

/**
 * Confere o `Security.salt` (SECURITY_SALT) antes de o CakePHP usá-lo (HMAC do cookie CSRF, entre outros).
 *
 * Recusa um salt vazio, curto ou público (o marcador `__SALT__` do config/app_local.example.php e o valor
 * que o config/.env.example já versionou): com um salt conhecido, qualquer um assina um cookie válido.
 */
class SaltSeguranca
{
    public const TAMANHO_MINIMO = 32;

    /**
     * Valores que já foram publicados no repositório e não podem ser usados por nenhuma instalação.
     */
    public const SALTS_PUBLICOS = [
        '__SALT__',
        'bbd64558436f91ddb556fc2c85b8956b5e93663db4789d28986677521fabbbeb',
    ];

    /**
     * @param mixed $salt O valor de `Security.salt`.
     * @return string O próprio salt, quando aceito.
     * @throws \RuntimeException Quando o salt está vazio, é curto ou é público.
     */
    public static function validar(mixed $salt): string
    {
        if (!is_string($salt) || strlen($salt) < self::TAMANHO_MINIMO) {
            throw new RuntimeException(sprintf(
                'SECURITY_SALT ausente ou com menos de %d caracteres. Gere um com: '
                . "php -r 'echo bin2hex(random_bytes(32));'",
                self::TAMANHO_MINIMO,
            ));
        }

        if (in_array($salt, self::SALTS_PUBLICOS, true)) {
            throw new RuntimeException(
                'SECURITY_SALT é um valor público (de um arquivo de exemplo). Gere um novo com: '
                . "php -r 'echo bin2hex(random_bytes(32));'",
            );
        }

        return $salt;
    }
}
