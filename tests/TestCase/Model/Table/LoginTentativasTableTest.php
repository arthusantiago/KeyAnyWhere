<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\LoginTentativasTable;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Table\LoginTentativasTable Test Case
 */
class LoginTentativasTableTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.LoginTentativas',
    ];

    private LoginTentativasTable $tentativas;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->tentativas = $this->fetchTable(LoginTentativasTable::class);
    }

    /**
     * @return void
     */
    public function testLimiteDeSenhasPorIp(): void
    {
        for ($i = 1; $i <= 50; $i++) {
            $this->assertTrue($this->tentativas->registrarSenha('203.0.113.1', "pessoa{$i}@example.com"));
        }

        $this->assertFalse($this->tentativas->registrarSenha('203.0.113.1', 'outra@example.com'));
        $this->assertTrue($this->tentativas->registrarSenha('203.0.113.2', 'outra@example.com'));
        // O código tem a contagem dele.
        $this->assertTrue($this->tentativas->registrarCodigo('203.0.113.1', 1));
    }

    /**
     * @return void
     */
    public function testLimiteDeCodigosPorIp(): void
    {
        for ($i = 1; $i <= 50; $i++) {
            $this->assertTrue($this->tentativas->registrarCodigo('203.0.113.1', $i));
        }

        $this->assertFalse($this->tentativas->registrarCodigo('203.0.113.1', 51));
        $this->assertTrue($this->tentativas->registrarCodigo('203.0.113.2', 51));
    }

    /**
     * Um acerto devolve só a própria tentativa do IP: quem tem uma conta não ganha tentativas infinitas nas
     * contas dos outros.
     *
     * @return void
     */
    public function testAcertoDevolveSoUmaTentativaDoIp(): void
    {
        for ($i = 1; $i <= 49; $i++) {
            $this->tentativas->registrarSenha('203.0.113.1', "pessoa{$i}@example.com");
        }
        $this->tentativas->registrarSenha('203.0.113.1', 'certa@example.com');
        $this->tentativas->liberarSenha('certa@example.com', '203.0.113.1');

        $this->assertTrue($this->tentativas->registrarSenha('203.0.113.1', 'mais@example.com'));
        $this->assertFalse($this->tentativas->registrarSenha('203.0.113.1', 'mais@example.com'));
    }

    /**
     * @return void
     */
    public function testAcertoDoCodigoZeraSoOUsuario(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->tentativas->registrarCodigo('203.0.113.1', 1);
            $this->tentativas->registrarCodigo('203.0.113.1', 2);
        }
        $this->tentativas->liberarCodigo(1, '203.0.113.1');

        $this->assertTrue($this->tentativas->registrarCodigo('203.0.113.1', 1));
        $this->assertFalse($this->tentativas->registrarCodigo('203.0.113.1', 2));
    }

    /**
     * @return void
     */
    public function testBancoNaoTemOEmailNemOIp(): void
    {
        $this->tentativas->registrarSenha('203.0.113.1', 'pessoa@example.com');

        $chaves = $this->tentativas->find()->all()->extract('chave')->toList();
        $this->assertCount(2, $chaves);
        $this->assertNotContains(hash('sha256', 'senha_conta:pessoa@example.com'), $chaves);
        foreach ($chaves as $chave) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $chave);
        }
    }
}
