<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\RecuperacaoSenha;
use App\Model\Table\RecuperacoesSenhaTable;
use App\Model\Table\UsersTable;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * App\Model\Table\RecuperacoesSenhaTable Test Case
 */
class RecuperacoesSenhaTableTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.Users',
        'app.RecuperacoesSenha',
        'app.Auditorias',
    ];

    private RecuperacoesSenhaTable $links;

    private UsersTable $users;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->links = $this->fetchTable(RecuperacoesSenhaTable::class);
        $this->users = $this->fetchTable(UsersTable::class);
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
     * @return string
     */
    private function criarToken(): string
    {
        $token = $this->links->criarToken($this->users->get(1));
        $this->assertIsString($token);

        return $token;
    }

    /**
     * @return void
     */
    public function testBancoGuardaSoOHashDoToken(): void
    {
        $token = $this->criarToken();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $token);

        $conexao = ConnectionManager::get('test');
        $this->assertInstanceOf(Connection::class, $conexao);
        $linha = $conexao->execute('SELECT * FROM recuperacoes_senha')->fetchAll('assoc');
        $this->assertCount(1, $linha);
        $this->assertSame(hash('sha256', $token), $linha[0]['token_hash']);
        $this->assertNotContains($token, $linha[0]);
        $this->assertSame(1, $linha[0]['user_id']);
    }

    /**
     * @return void
     */
    public function testLinkValeUmaHora(): void
    {
        $inicio = new DateTime('2026-01-10 12:00:00');
        DateTime::setTestNow($inicio);
        $token = $this->criarToken();

        DateTime::setTestNow($inicio->addSeconds(3599));
        $this->assertInstanceOf(RecuperacaoSenha::class, $this->links->validarToken($token));

        DateTime::setTestNow($inicio->addSeconds(3600));
        $this->assertNull($this->links->validarToken($token));
        $this->assertFalse($this->links->consumir(hash('sha256', $token)));
    }

    /**
     * Validar não consome (o verificador de links de um e-mail abre o endereço antes da pessoa); consumir
     * só funciona uma vez.
     *
     * @return void
     */
    public function testConsumirSoFuncionaUmaVez(): void
    {
        $token = $this->criarToken();
        $this->links->validarToken($token);
        $hash = $this->links->validarToken($token)?->token_hash;
        $this->assertIsString($hash);

        $this->assertTrue($this->links->consumir($hash));
        $this->assertFalse($this->links->consumir($hash));
        $this->assertNull($this->links->validarToken($token));
    }

    /**
     * Um terceiro que pede links para o e-mail da pessoa não invalida o que ela já recebeu.
     *
     * @return void
     */
    public function testLinkNovoNaoCancelaOAnterior(): void
    {
        $primeiro = $this->criarToken();
        $segundo = $this->criarToken();

        $this->assertNotSame($primeiro, $segundo);
        $this->assertNotNull($this->links->validarToken($primeiro));
        $this->assertNotNull($this->links->validarToken($segundo));
    }

    /**
     * @return void
     */
    public function testCriarApagaOsVencidos(): void
    {
        $inicio = new DateTime('2026-01-10 12:00:00');
        DateTime::setTestNow($inicio);
        $this->criarToken();
        DateTime::setTestNow($inicio->addMinutes(30));
        $emAberto = $this->criarToken();
        DateTime::setTestNow($inicio->addMinutes(60));
        $this->criarToken();

        $this->assertSame(2, $this->links->find()->count());
        $this->assertNotNull($this->links->validarToken($emAberto));
    }

    /**
     * @param string $token
     * @return void
     */
    #[DataProvider('tokensForaDoFormato')]
    public function testTokenForaDoFormatoNaoVale(string $token): void
    {
        $this->criarToken();
        $this->assertNull($this->links->validarToken($token));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function tokensForaDoFormato(): array
    {
        return [
            'vazio' => [''],
            'curto' => [str_repeat('a', 63)],
            'longo' => [str_repeat('a', 65)],
            'maiúsculas' => [str_repeat('A', 64)],
            'quebra de linha no fim' => [str_repeat('a', 64) . "\n"],
            'inexistente' => [str_repeat('a', 64)],
        ];
    }

    /**
     * O usuário lido antes de o e-mail mudar: o link iria para o endereço antigo.
     *
     * @return void
     */
    public function testNaoCriaParaEmailQueMudouNemParaUsuarioExcluido(): void
    {
        $lido = $this->users->get(1);
        $this->users->updateAll(['email' => 'novo@example.com'], ['id' => 1]);
        $this->assertNull($this->links->criarToken($lido));

        $this->users->deleteAll(['id' => 1]);
        $this->assertNull($this->links->criarToken($lido));
        $this->assertSame(0, $this->links->find()->count());
    }

    /**
     * @return void
     */
    public function testTrocarSenhaOuEmailCancelaOsLinks(): void
    {
        foreach (['password' => 'Aa1!' . bin2hex(random_bytes(8)), 'email' => 'novo@example.com'] as $campo => $valor) {
            $this->criarToken();
            $this->criarToken();
            $user = $this->users->get(1);
            $user->set($campo, $valor);
            $this->assertNotFalse($this->users->save($user));

            $this->assertSame(0, $this->links->find()->count(), $campo);
        }
    }

    /**
     * @return void
     */
    public function testOutraAlteracaoOuOutroUsuarioNaoCancelaOsLinks(): void
    {
        $this->criarToken();
        $user = $this->users->get(1);
        $user->username = 'outro.nome';
        $this->assertNotFalse($this->users->save($user));

        $outro = $this->users->newEntity([
            'username' => 'outra.pessoa',
            'email' => 'outra@example.com',
            'password' => 'Aa1!' . bin2hex(random_bytes(8)),
        ]);
        $this->assertNotFalse($this->users->save($outro));

        $this->assertSame(1, $this->links->find()->count());
    }

    /**
     * @return void
     */
    public function testExcluirOUsuarioApagaOsLinks(): void
    {
        $this->criarToken();
        $this->users->deleteAll(['id' => 1]);

        $this->assertSame(0, $this->links->find()->count());
    }
}
