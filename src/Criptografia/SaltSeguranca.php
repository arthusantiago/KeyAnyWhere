<?php
declare(strict_types=1);

namespace App\Criptografia;

use RuntimeException;

/**
 * Confere o `Security.salt` (SECURITY_SALT) antes de o CakePHP usá-lo (HMAC do cookie CSRF, entre outros).
 *
 * Recusa um salt vazio ou curto.
 */
class SaltSeguranca
{
    public const TAMANHO_MINIMO = 32;

    /**
     * @param mixed $salt O valor de `Security.salt`.
     * @return string O próprio salt, quando aceito.
     * @throws \RuntimeException Quando o salt está vazio ou é curto.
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

        return $salt;
    }
}
