<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Command\TrocarChaveCommand;
use App\Criptografia\Criptografia;
use App\Criptografia\DescriptografiaException;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;
use Cake\TestSuite\TestCase;
use function Cake\Core\env;

/**
 * @uses \App\Command\TrocarChaveCommand
 * @uses \App\Criptografia\TrocaChave
 */
class TrocarChaveCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = ['app.Categorias', 'app.Entradas', 'app.Users', 'app.Auditorias'];

    private Connection $conexao;

    private string $chaveAtual;

    private string $chaveNova;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $conexao = ConnectionManager::get('test');
        assert($conexao instanceof Connection);
        $this->conexao = $conexao;
        $this->chaveAtual = (string)env('KEY_CRIPTOGRAFIC');
        $this->chaveNova = sodium_bin2hex(sodium_crypto_secretbox_keygen());
        $this->defineVariavel('KEY_CRIPTOGRAFIC_NOVA', $this->chaveNova);
        // A fixture guarda um texto puro no segredo do 2FA.
        $this->conexao->update('users', ['tfa_secret' => Criptografia::criptografar('SEGREDO2FA')], ['id' => 1]);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $this->defineVariavel('KEY_CRIPTOGRAFIC', $this->chaveAtual);
        $this->defineVariavel('KEY_CRIPTOGRAFIC_NOVA', null);
        parent::tearDown();
    }

    /**
     * @param string $nome
     * @param string|null $valor
     * @return void
     */
    private function defineVariavel(string $nome, ?string $valor): void
    {
        if ($valor === null) {
            unset($_ENV[$nome], $_SERVER[$nome]);
            putenv($nome);

            return;
        }
        $_ENV[$nome] = $_SERVER[$nome] = $valor;
        putenv("{$nome}={$valor}");
    }

    /**
     * Tudo o que está nas três tabelas, como está no banco.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function banco(): array
    {
        $banco = [];
        foreach (array_keys(TrocarChaveCommand::camposCriptografados()) as $tabela) {
            $banco[$tabela] = $this->conexao->execute("SELECT * FROM {$tabela} ORDER BY id")->fetchAll('assoc');
        }

        return $banco;
    }

    /**
     * O banco com os campos criptografados abertos com a chave.
     *
     * @param string $chave
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function bancoAberto(string $chave): array
    {
        $banco = $this->banco();
        foreach (TrocarChaveCommand::camposCriptografados() as $tabela => $campos) {
            foreach ($banco[$tabela] as $i => $linha) {
                foreach ($campos as $campo) {
                    if ((string)$linha[$campo] !== '') {
                        $banco[$tabela][$i][$campo] = Criptografia::descriptografar($linha[$campo], $chave);
                    }
                }
            }
        }

        return $banco;
    }

    /**
     * Todos os campos passam a abrir com a chave nova, com o mesmo texto; nenhuma outra coluna muda.
     *
     * @return void
     */
    public function testTrocaTudoSemMudarOsDados(): void
    {
        $antes = $this->bancoAberto($this->chaveAtual);
        $this->assertSame('SenhaSuperSecreta123!', $antes['entradas'][0]['password']);

        $this->exec('trocar_chave');

        $this->assertExitSuccess();
        $this->assertOutputContains('Trocados: 7. Já estavam com a chave nova: 0.');
        $this->assertSame($antes, $this->bancoAberto($this->chaveNova));
        $this->assertSame(0, (int)$this->conexao->execute('SELECT count(*) FROM auditorias')->fetchColumn(0));
        foreach ($this->banco()['entradas'] as $linha) {
            try {
                Criptografia::descriptografar($linha['password'], $this->chaveAtual);
                $this->fail('A chave antiga ainda abre a senha.');
            } catch (DescriptografiaException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * Campo sem nada guardado continua como está.
     *
     * @return void
     */
    public function testCampoVazioFicaComoEsta(): void
    {
        $this->conexao->update('entradas', ['link' => null], ['id' => 1]);
        $this->conexao->update('users', ['tfa_secret' => null], ['id' => 1]);

        $this->exec('trocar_chave');

        $this->assertExitSuccess();
        $this->assertOutputContains('Trocados: 5.');
        $this->assertNull($this->banco()['entradas'][0]['link']);
        $this->assertNull($this->banco()['users'][0]['tfa_secret']);
    }

    /**
     * Um só valor ilegível impede a troca inteira, e a mensagem diz onde ele está.
     *
     * @return void
     */
    public function testValorIlegivelNaoTrocaNada(): void
    {
        $this->conexao->update('users', ['tfa_secret' => 'texto puro'], ['id' => 1]);
        $antes = $this->banco();

        $this->exec('trocar_chave');

        $this->assertExitError();
        $this->assertErrorContains('users #1 (tfa_secret)');
        $this->assertErrorContains('Nada foi alterado.');
        $this->assertSame($antes, $this->banco());
    }

    /**
     * Uma falha no meio desfaz o que já tinha sido trocado: aqui o banco altera o que foi gravado na
     * última tabela.
     *
     * @return void
     */
    public function testFalhaNoMeioDesfazTudo(): void
    {
        $this->conexao->execute(
            'CREATE FUNCTION estraga_teste() RETURNS trigger LANGUAGE plpgsql AS '
            . "\$\$ BEGIN NEW.tfa_secret := 'estragado'; RETURN NEW; END \$\$",
        );
        $this->conexao->execute(
            'CREATE TRIGGER estraga_teste BEFORE UPDATE ON users FOR EACH ROW EXECUTE FUNCTION estraga_teste()',
        );
        try {
            $antes = $this->banco();
            $this->exec('trocar_chave');

            $this->assertExitError();
            $this->assertSame($antes, $this->banco());
        } finally {
            $this->conexao->execute('DROP FUNCTION estraga_teste() CASCADE');
        }
    }

    /**
     * Rodar de novo não estraga nada, e um valor que ficou com a chave antiga é trocado.
     *
     * @return void
     */
    public function testRodarDeNovoCompletaATroca(): void
    {
        $this->exec('trocar_chave');
        $this->assertExitSuccess();
        $trocado = $this->banco();

        $this->exec('trocar_chave');
        $this->assertExitSuccess();
        $this->assertOutputContains('Trocados: 0. Já estavam com a chave nova: 7.');
        $this->assertSame($trocado, $this->banco());

        $atrasado = Criptografia::criptografar('gravada depois', $this->chaveAtual);
        $this->conexao->update('entradas', ['password' => $atrasado], ['id' => 1]);
        $this->exec('trocar_chave');
        $this->assertExitSuccess();
        $this->assertOutputContains('Trocados: 1. Já estavam com a chave nova: 6.');
        $this->assertSame('gravada depois', $this->bancoAberto($this->chaveNova)['entradas'][0]['password']);
    }

    /**
     * A conferência não muda nada, e só passa com a chave que abre tudo.
     *
     * @return void
     */
    public function testConferir(): void
    {
        $this->defineVariavel('KEY_CRIPTOGRAFIC_NOVA', null);
        $antes = $this->banco();

        $this->exec('trocar_chave --conferir');
        $this->assertExitSuccess();
        $this->assertOutputContains('Abrem com a chave atual: 7. Com a nova: 0.');

        $this->defineVariavel('KEY_CRIPTOGRAFIC', $this->chaveNova);
        $this->exec('trocar_chave --conferir');
        $this->assertExitError();
        $this->assertErrorContains('7 valor(es) não abrem');
        $this->assertSame($antes, $this->banco());
    }

    /**
     * Sem uma chave nova válida e diferente da atual, nada é feito.
     *
     * @return void
     */
    public function testChaveNovaRecusada(): void
    {
        $antes = $this->banco();
        $casos = [
            ['', 'Informe a chave nova.'],
            ['abcd', 'A chave nova é inválida.'],
            [strtoupper($this->chaveAtual), 'A chave nova é igual à atual.'],
        ];
        foreach ($casos as [$chave, $mensagem]) {
            $this->defineVariavel('KEY_CRIPTOGRAFIC_NOVA', $chave);
            $this->exec('trocar_chave');
            $this->assertExitError();
            $this->assertErrorContains($mensagem);
        }

        $this->defineVariavel('KEY_CRIPTOGRAFIC_NOVA', $this->chaveNova);
        $this->defineVariavel('KEY_CRIPTOGRAFIC', '');
        $this->exec('trocar_chave');
        $this->assertExitError();
        $this->assertErrorContains('A chave atual está ausente ou é inválida.');
        $this->assertSame($antes, $this->banco());
    }

    /**
     * As chaves não aparecem na saída.
     *
     * @return void
     */
    public function testChavesForaDaSaida(): void
    {
        $this->exec('trocar_chave');

        $this->assertOutputNotContains($this->chaveAtual);
        $this->assertOutputNotContains($this->chaveNova);
    }

    /**
     * Todo campo que uma entidade cifra está na lista da troca: um esquecido ficaria ilegível.
     *
     * @return void
     */
    public function testNenhumCampoCifradoFicaDeFora(): void
    {
        $cifrados = 0;
        foreach (glob(dirname(__DIR__, 3) . '/src/Model/Entity/*.php') ?: [] as $arquivo) {
            $cifrados += substr_count((string)file_get_contents($arquivo), 'Criptografia::criptografar(');
        }

        $this->assertSame($cifrados, count(array_merge(...array_values(TrocarChaveCommand::camposCriptografados()))));
    }

    /**
     * O resultado e a recusa saem no idioma da instalação.
     *
     * @return void
     */
    public function testEmEspanhol(): void
    {
        $idioma = I18n::getLocale();
        I18n::setLocale('es');
        try {
            $this->exec('trocar_chave --conferir');
            $this->assertExitSuccess();
            $this->assertOutputContains('Se abren con la clave actual: 7. Con la nueva: 0.');

            $this->defineVariavel('KEY_CRIPTOGRAFIC_NOVA', $this->chaveAtual);
            $this->exec('trocar_chave');
            $this->assertExitError();
            $this->assertErrorContains('La clave nueva es igual a la actual.');
            $this->assertErrorContains('No se modificó nada.');
        } finally {
            I18n::setLocale($idioma);
        }
    }

    /**
     * O número do registro sai como está no banco, sem separador de milhar.
     *
     * @return void
     */
    public function testRegistroIlegivelMostraOIdSemFormatar(): void
    {
        $this->conexao->update('categorias', ['id' => 1234567, 'nome' => 'ilegível'], ['id' => 1]);

        $this->exec('trocar_chave --conferir');

        $this->assertExitError();
        $this->assertErrorContains('categorias #1234567 (nome)');
    }
}
