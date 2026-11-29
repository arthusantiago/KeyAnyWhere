<?php
declare(strict_types=1);

namespace App\Test\TestCase\Criptografia;

use App\Criptografia\SaltSeguranca;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * O SECURITY_SALT não pode ser vazio, curto nem um valor que já foi publicado num arquivo de exemplo.
 */
class SaltSegurancaTest extends TestCase
{
    /**
     * @return array<string, array{mixed}>
     */
    public static function saltsRecusados(): array
    {
        return [
            'nulo' => [null],
            'vazio' => [''],
            'curto' => [str_repeat('a', SaltSeguranca::TAMANHO_MINIMO - 1)],
            'marcador do app_local.example.php' => ['__SALT__'],
            'o que o .env.example versionou' => ['bbd64558436f91ddb556fc2c85b8956b5e93663db4789d28986677521fabbbeb'],
        ];
    }

    /**
     * @param mixed $salt
     * @return void
     */
    #[DataProvider('saltsRecusados')]
    public function testRecusaSaltInseguro(mixed $salt): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SECURITY_SALT');

        SaltSeguranca::validar($salt);
    }

    /**
     * @return void
     */
    public function testAceitaSaltGerado(): void
    {
        $salt = bin2hex(random_bytes(32));

        $this->assertSame($salt, SaltSeguranca::validar($salt));
        $minimo = str_repeat('b', SaltSeguranca::TAMANHO_MINIMO);
        $this->assertSame($minimo, SaltSeguranca::validar($minimo));
    }
}
