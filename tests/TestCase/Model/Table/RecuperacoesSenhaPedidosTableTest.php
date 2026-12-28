<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Table\RecuperacoesSenhaPedidosTable;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Table\RecuperacoesSenhaPedidosTable Test Case
 */
class RecuperacoesSenhaPedidosTableTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.RecuperacoesSenhaPedidos',
    ];

    private RecuperacoesSenhaPedidosTable $pedidos;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->pedidos = $this->fetchTable(RecuperacoesSenhaPedidosTable::class);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        DateTime::setTestNow(null);
        parent::tearDown();
    }

    /**
     * Vale para a conta, venha o pedido de onde vier, e não atinge as outras.
     *
     * @return void
     */
    public function testLimitePorConta(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->assertTrue($this->pedidos->registrar('203.0.113.' . $i, 'pessoa@example.com'));
        }

        $this->assertFalse($this->pedidos->registrar('203.0.113.99', 'pessoa@example.com'));
        $this->assertTrue($this->pedidos->registrar('203.0.113.99', 'outra@example.com'));
    }

    /**
     * @return void
     */
    public function testLimitePorIp(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->assertTrue($this->pedidos->registrar('203.0.113.1', "pessoa{$i}@example.com"));
        }

        $this->assertFalse($this->pedidos->registrar('203.0.113.1', 'pessoa21@example.com'));
        $this->assertTrue($this->pedidos->registrar('203.0.113.2', 'pessoa21@example.com'));
    }

    /**
     * Insistir depois do limite não o prolonga: senão um terceiro impediria a pessoa de recuperar a senha.
     *
     * @return void
     */
    public function testPedidoRecusadoNaoContaEAJanelaTermina(): void
    {
        $inicio = new DateTime('2026-01-10 12:00:00');
        DateTime::setTestNow($inicio);
        for ($i = 1; $i <= 5; $i++) {
            $this->pedidos->registrar('203.0.113.' . $i, 'pessoa@example.com');
        }

        DateTime::setTestNow($inicio->addSeconds(3599));
        $this->assertFalse($this->pedidos->registrar('203.0.113.50', 'pessoa@example.com'));
        $this->assertSame(10, $this->pedidos->find()->count());

        DateTime::setTestNow($inicio->addSeconds(3600));
        $this->assertTrue($this->pedidos->registrar('203.0.113.50', 'pessoa@example.com'));
        // Os vencidos foram apagados.
        $this->assertSame(2, $this->pedidos->find()->count());
    }

    /**
     * @return void
     */
    public function testBancoNaoTemOEmailNemOIp(): void
    {
        $this->pedidos->registrar('203.0.113.1', 'pessoa@example.com');

        $conexao = ConnectionManager::get('test');
        $this->assertInstanceOf(Connection::class, $conexao);
        $conteudo = (string)json_encode(
            $conexao->execute('SELECT * FROM recuperacoes_senha_pedidos')->fetchAll('assoc'),
        );
        $this->assertStringNotContainsString('pessoa', $conteudo);
        $this->assertStringNotContainsString('203.0.113.1', $conteudo);
        // Nem o hash simples, que se descobre por tentativa.
        $this->assertStringNotContainsString(hash('sha256', 'conta:pessoa@example.com'), $conteudo);
    }
}
