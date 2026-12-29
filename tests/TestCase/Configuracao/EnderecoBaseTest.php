<?php
declare(strict_types=1);

namespace App\Test\TestCase\Configuracao;

use App\Configuracao\EnderecoBase;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @uses \App\Configuracao\EnderecoBase
 */
class EnderecoBaseTest extends TestCase
{
    /**
     * @param mixed $url
     * @param string|null $esperado
     * @param bool $debug
     * @return void
     */
    #[DataProvider('enderecos')]
    public function testValidar(mixed $url, ?string $esperado, bool $debug = false): void
    {
        Configure::write('debug', $debug);
        Configure::write('App.fullBaseUrlConfigurada', $url);

        $this->assertSame($esperado, EnderecoBase::validar($url));
        $this->assertSame($esperado, EnderecoBase::configurado());
    }

    /**
     * @return array<string, array{0: mixed, 1: string|null, 2?: bool}>
     */
    public static function enderecos(): array
    {
        return [
            'https' => ['https://senhas.example.com', 'https://senhas.example.com'],
            'com porta e barra' => ['https://senhas.example.com:8443/', 'https://senhas.example.com:8443'],
            'http' => ['http://senhas.example.com', null],
            'http em desenvolvimento' => ['http://localhost:8765', 'http://localhost:8765', true],
            'sem esquema' => ['senhas.example.com', null],
            'outro esquema' => ['ftp://senhas.example.com', null, true],
            'com caminho' => ['https://senhas.example.com/x', null],
            'com usuário' => ['https://senhas.example.com@outro.example', null],
            'com quebra de linha' => ["https://senhas.example.com\n", null],
            'texto antes' => ['x https://senhas.example.com', null],
            'vazio' => ['', null],
            'ausente' => [null, null],
            'opção sem valor' => [true, null],
        ];
    }
}
