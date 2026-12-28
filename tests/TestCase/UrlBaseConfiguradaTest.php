<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O config/bootstrap.php, num processo à parte, com um cabeçalho Host forjado: o CakePHP o usa como
 * endereço da aplicação quando não há um configurado, e `App.fullBaseUrlConfigurada` (de onde sai o link da
 * recuperação de senha) nunca o recebe.
 */
class UrlBaseConfiguradaTest extends TestCase
{
    /**
     * @param string $configurada
     * @param array<string, string|null> $esperado
     * @return void
     */
    #[DataProvider('ambientes')]
    public function testHostForjadoNaoViraEnderecoConfigurado(string $configurada, array $esperado): void
    {
        $codigo = 'require $argv[1] . "/vendor/autoload.php"; require $argv[1] . "/config/bootstrap.php";'
            . 'echo "\n", json_encode(['
            . '"cake" => Cake\Routing\Router::fullBaseUrl(),'
            . '"configurada" => Cake\Core\Configure::read("App.fullBaseUrlConfigurada")]);';
        $processo = proc_open(
            [PHP_BINARY, '-d', 'variables_order=EGPCS', '-r', $codigo, dirname(__DIR__, 2)],
            [1 => ['pipe', 'w']],
            $pipes,
            null,
            ['HTTP_HOST' => 'atacante.example', 'APP_FULL_BASE_URL' => $configurada] + getenv(),
        );
        $this->assertIsResource($processo);
        $saida = (string)stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $this->assertSame(0, proc_close($processo), $saida);

        $linhas = explode("\n", trim($saida));
        $this->assertSame($esperado, json_decode((string)end($linhas), true));
    }

    /**
     * @return array<string, array{string, array<string, string|null>}>
     */
    public static function ambientes(): array
    {
        return [
            'sem endereço configurado' => ['', ['cake' => 'http://atacante.example', 'configurada' => null]],
            'com endereço configurado' => [
                'https://senhas.example.com',
                ['cake' => 'https://senhas.example.com', 'configurada' => 'https://senhas.example.com'],
            ],
        ];
    }
}
