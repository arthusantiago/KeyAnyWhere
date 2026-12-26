<?php
declare(strict_types=1);

namespace App\Criptografia;

use SensitiveParameter;
use SodiumException;

/**
 * Responsável por todo o processo de criptografia de descriptografia
 */
class Criptografia
{
    /**
     * Criptografa o texto informado.
     *
     * @param string $textoPuro
     * @param string|null $chave Em hexadecimal; nulo usa a da instalação. Só a troca de chave informa outra.
     * @return string
     * @throws \App\Criptografia\DescriptografiaException Sem a chave, ou com uma malformada.
     */
    public static function criptografar(string $textoPuro, #[SensitiveParameter] ?string $chave = null): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $encrypted = sodium_crypto_secretbox(
            $textoPuro,
            $nonce,
            self::chave($chave),
        );

        sodium_memzero($textoPuro);

        return sodium_bin2hex($nonce . $encrypted);
    }

    /**
     * Descriptografa o texto informado.
     *
     * A falha é sempre uma exceção, nunca um texto: um texto de erro seria mostrado no lugar do dado, e quem
     * salvasse a tela o gravaria por cima dele. A exceção original não vai junto, para nada do dado ou da
     * chave chegar ao log.
     *
     * @param string $strCriptografada
     * @param string|null $chave Em hexadecimal; nulo usa a da instalação. Só a troca de chave informa outra.
     * @return string
     * @throws \App\Criptografia\DescriptografiaException
     */
    public static function descriptografar(
        string $strCriptografada,
        #[SensitiveParameter] ?string $chave = null,
    ): string {
        $chave = self::chave($chave);

        try {
            $decoded = sodium_hex2bin($strCriptografada);
            $nonce = substr($decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $ciphertext = substr($decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $textoPuro = sodium_crypto_secretbox_open($ciphertext, $nonce, $chave);
        } catch (SodiumException) {
            $textoPuro = false;
        }

        if ($textoPuro === false) {
            throw new DescriptografiaException('Não foi possível descriptografar o dado.');
        }

        return $textoPuro;
    }

    /**
     * Se a chave, em hexadecimal, pode ser usada para cifrar.
     *
     * @param string $chave
     * @return bool
     */
    public static function chaveValida(#[SensitiveParameter] string $chave): bool
    {
        try {
            self::chave($chave);
        } catch (DescriptografiaException) {
            return false;
        }

        return true;
    }

    /**
     * A chave em binário: a informada ou, com nulo, a da instalação (KEY_CRIPTOGRAFIC).
     *
     * @param string|null $informada
     * @return string
     * @throws \App\Criptografia\DescriptografiaException Sem a chave, ou com uma malformada.
     */
    private static function chave(#[SensitiveParameter] ?string $informada): string
    {
        try {
            $chave = sodium_hex2bin($informada ?? (string)env('KEY_CRIPTOGRAFIC'));
        } catch (SodiumException) {
            $chave = '';
        }

        if (strlen($chave) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new DescriptografiaException('KEY_CRIPTOGRAFIC ausente ou inválida.');
        }

        return $chave;
    }
}
