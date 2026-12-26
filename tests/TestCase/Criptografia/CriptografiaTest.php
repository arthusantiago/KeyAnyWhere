<?php
declare(strict_types=1);

namespace App\Test\TestCase\Criptografia;

use App\Criptografia\Criptografia;
use App\Criptografia\DescriptografiaException;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use function Cake\Core\env;

/**
 * App\Criptografia\Criptografia Test Case
 *
 * @uses \App\Criptografia\Criptografia
 */
class CriptografiaTest extends TestCase
{
    /**
     * Test criptografar - Basic encryption with simple text
     *
     * @return void
     */
    public function testCriptografarSimpleText(): void
    {
        $plainText = 'Hello, World!';
        $encrypted = Criptografia::criptografar($plainText);

        // Encrypted text should not be empty
        $this->assertNotEmpty($encrypted);

        // Encrypted text should be a string
        $this->assertIsString($encrypted);

        // Encrypted text should be different from plain text
        $this->assertNotEquals($plainText, $encrypted);

        // Encrypted text should be hex encoded (contains only hex characters)
        $this->assertTrue(ctype_xdigit($encrypted), 'Encrypted text should be hex encoded');
    }

    /**
     * Test criptografar - Encryption with empty string
     *
     * @return void
     */
    public function testCriptografarEmptyString(): void
    {
        $plainText = '';
        $encrypted = Criptografia::criptografar($plainText);

        // Empty string should still be encrypted
        $this->assertNotEmpty($encrypted);
        $this->assertIsString($encrypted);
        $this->assertTrue(ctype_xdigit($encrypted));
    }

    /**
     * Test criptografar - Encryption with special characters
     *
     * @return void
     */
    public function testCriptografarSpecialCharacters(): void
    {
        $plainText = '!@#$%^&*()_+-=[]{}|;:,.<>?/~`';
        $encrypted = Criptografia::criptografar($plainText);

        $this->assertNotEmpty($encrypted);
        $this->assertIsString($encrypted);
        $this->assertNotEquals($plainText, $encrypted);
        $this->assertTrue(ctype_xdigit($encrypted));
    }

    /**
     * Test criptografar - Encryption with unicode characters
     *
     * @return void
     */
    public function testCriptografarUnicodeCharacters(): void
    {
        $plainText = 'Héllo Wørld! 中文 テスト';
        $encrypted = Criptografia::criptografar($plainText);

        $this->assertNotEmpty($encrypted);
        $this->assertIsString($encrypted);
        $this->assertNotEquals($plainText, $encrypted);
        $this->assertTrue(ctype_xdigit($encrypted));
    }

    /**
     * Test criptografar - Encryption with large text
     *
     * @return void
     */
    public function testCriptografarLargeText(): void
    {
        $plainText = str_repeat('Lorem ipsum dolor sit amet, consectetur adipiscing elit. ', 100);
        $encrypted = Criptografia::criptografar($plainText);

        $this->assertNotEmpty($encrypted);
        $this->assertIsString($encrypted);
        $this->assertNotEquals($plainText, $encrypted);
        $this->assertTrue(ctype_xdigit($encrypted));
    }

    /**
     * Test criptografar - Same plaintext produces different ciphertext (due to random nonce)
     *
     * @return void
     */
    public function testCriptografarRandomNonce(): void
    {
        $plainText = 'Same text';
        $encrypted1 = Criptografia::criptografar($plainText);
        $encrypted2 = Criptografia::criptografar($plainText);

        // Different encryptions should produce different ciphertext (due to random nonce)
        $this->assertNotEquals($encrypted1, $encrypted2);
    }

    /**
     * Test descriptografar - Basic decryption
     *
     * @return void
     */
    public function testDescriptografarSimpleText(): void
    {
        $plainText = 'Hello, World!';
        $encrypted = Criptografia::criptografar($plainText);
        $decrypted = Criptografia::descriptografar($encrypted);

        $this->assertEquals($plainText, $decrypted);
    }

    /**
     * Test descriptografar - Decryption with empty string
     *
     * @return void
     */
    public function testDescriptografarEmptyString(): void
    {
        $plainText = '';
        $encrypted = Criptografia::criptografar($plainText);
        $decrypted = Criptografia::descriptografar($encrypted);

        $this->assertEquals($plainText, $decrypted);
    }

    /**
     * Test descriptografar - Decryption with special characters
     *
     * @return void
     */
    public function testDescriptografarSpecialCharacters(): void
    {
        $plainText = '!@#$%^&*()_+-=[]{}|;:,.<>?/~`';
        $encrypted = Criptografia::criptografar($plainText);
        $decrypted = Criptografia::descriptografar($encrypted);

        $this->assertEquals($plainText, $decrypted);
    }

    /**
     * Test descriptografar - Decryption with unicode characters
     *
     * @return void
     */
    public function testDescriptografarUnicodeCharacters(): void
    {
        $plainText = 'Héllo Wørld! 中文 テスト';
        $encrypted = Criptografia::criptografar($plainText);
        $decrypted = Criptografia::descriptografar($encrypted);

        $this->assertEquals($plainText, $decrypted);
    }

    /**
     * Test descriptografar - Decryption with large text
     *
     * @return void
     */
    public function testDescriptografarLargeText(): void
    {
        $plainText = str_repeat('Lorem ipsum dolor sit amet, consectetur adipiscing elit. ', 100);
        $encrypted = Criptografia::criptografar($plainText);
        $decrypted = Criptografia::descriptografar($encrypted);

        $this->assertEquals($plainText, $decrypted);
    }

    /**
     * Dados que não podem ser descriptografados.
     *
     * @return array<string, array{string}>
     */
    public static function dadosIlegiveisProvider(): array
    {
        return [
            'hexadecimal inválido' => ['not_a_valid_hex_string!@#$'],
            'vazio' => [''],
            'menor que o nonce' => ['abcdef0123'],
            'só o nonce' => [str_repeat('ab', SODIUM_CRYPTO_SECRETBOX_NONCEBYTES)],
            'não cifrado com esta chave' => [str_repeat('ab', 60)],
        ];
    }

    /**
     * O erro é uma exceção, nunca um texto: quem chama não tem como confundi-lo com o dado.
     *
     * @param string $dado
     * @return void
     */
    #[DataProvider('dadosIlegiveisProvider')]
    public function testDescriptografarDadoIlegivelLancaExcecao(string $dado): void
    {
        $this->expectException(DescriptografiaException::class);
        $this->expectExceptionMessage('Não foi possível descriptografar o dado');

        Criptografia::descriptografar($dado);
    }

    /**
     * Um dado adulterado é recusado.
     *
     * @return void
     */
    public function testDescriptografarDadoAdulterado(): void
    {
        $cifrado = Criptografia::criptografar('Original text');
        $adulterado = substr($cifrado, 0, -2) . (str_ends_with($cifrado, '00') ? '11' : '00');

        $this->expectException(DescriptografiaException::class);

        Criptografia::descriptografar($adulterado);
    }

    /**
     * @param string $chave
     * @return void
     */
    private function defineChave(string $chave): void
    {
        $_ENV['KEY_CRIPTOGRAFIC'] = $_SERVER['KEY_CRIPTOGRAFIC'] = $chave;
        putenv('KEY_CRIPTOGRAFIC=' . $chave);
    }

    /**
     * Sem a chave (ou com uma malformada), a exceção aponta a variável, sem mostrar o valor.
     *
     * @return void
     */
    public function testDescriptografarSemChaveValida(): void
    {
        $cifrado = Criptografia::criptografar('texto');
        $chave = (string)env('KEY_CRIPTOGRAFIC');

        foreach (['', 'abcd', 'chave-invalida'] as $invalida) {
            try {
                $this->defineChave($invalida);
                Criptografia::descriptografar($cifrado);
                $this->fail('Devia lançar exceção');
            } catch (DescriptografiaException $ex) {
                $this->assertSame('KEY_CRIPTOGRAFIC ausente ou inválida.', $ex->getMessage());
            } finally {
                $this->defineChave($chave);
            }
        }
    }

    /**
     * Test criptografar and descriptografar roundtrip with various texts
     *
     * @return void
     */
    public function testEncryptDecryptRoundtrip(): void
    {
        $testTexts = [
            'Simple text',
            'Text with numbers 12345',
            'Text with special chars !@#$%',
            'Very long text ' . str_repeat('x', 1000),
            'Múltiple líneas\nde\ntexto',
            '{"json": "data", "nested": {"value": 123}}',
        ];

        foreach ($testTexts as $text) {
            $encrypted = Criptografia::criptografar($text);
            $decrypted = Criptografia::descriptografar($encrypted);

            $this->assertEquals(
                $text,
                $decrypted,
                'Roundtrip failed for text: ' . substr($text, 0, 50),
            );
        }
    }

    /**
     * Test criptografar - Output length consistency
     *
     * @return void
     */
    public function testCriptografarOutputLength(): void
    {
        $plainText1 = 'short';
        $plainText2 = 'a much longer text here';

        $encrypted1 = Criptografia::criptografar($plainText1);
        $encrypted2 = Criptografia::criptografar($plainText2);

        // Both should be encrypted properly
        $this->assertNotEmpty($encrypted1);
        $this->assertNotEmpty($encrypted2);

        // Both should contain the nonce (SODIUM_CRYPTO_SECRETBOX_NONCEBYTES = 24)
        // Plus the ciphertext
        // Hex encoded: nonce is 48 hex chars (24 bytes * 2)
        // Ciphertext varies
        $this->assertTrue(strlen($encrypted1) > 48, 'Should contain nonce + ciphertext');
        $this->assertTrue(strlen($encrypted2) > 48, 'Should contain nonce + ciphertext');
    }
}
