<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Log\Seguranca;
use App\Model\Table\AuditoriasTable;
use App\Model\Table\LinksRecuperacaoAdministradorTable;
use App\Model\Table\RecuperacoesSenhaTable;
use App\Service\RecuperacaoAdministrador;
use App\Service\RecuperacaoAdministradorException;
use App\Test\TestCase\Log\CapturaLogSegurancaTrait;
use Cake\Database\Exception\QueryException;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * Gerar e cancelar o link, como um comando (do core ou de um plugin) chama.
 *
 * @uses \App\Service\RecuperacaoAdministrador
 * @uses \App\Model\Table\LinksRecuperacaoAdministradorTable
 */
class RecuperacaoAdministradorTest extends TestCase
{
    use CapturaLogSegurancaTrait;
    use RecuperacaoAdministradorTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.Users',
        'app.Sessions',
        'app.Auditorias',
        'app.EventosSeguranca',
        'app.LoginTentativas',
        'app.RecuperacoesSenha',
        'app.LinksRecuperacaoAdministrador',
    ];

    private RecuperacaoAdministrador $recuperacao;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararAdministrador();
        $this->recuperacao = new RecuperacaoAdministrador();
    }

    /**
     * @return void
     */
    public function testGerarLink(): void
    {
        DateTime::setTestNow('2026-12-29 10:00:00');

        $gerado = $this->recuperacao->gerarLink($this->administrador());

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $gerado->token);
        $this->assertSame(DateTime::now()->getTimestamp() + 3600, $gerado->expira->getTimestamp());
        $this->assertSame(
            'https://senhas.example.com/users/recuperar-administrador/' . $gerado->token,
            $gerado->endereco('https://senhas.example.com'),
        );
        $link = $this->linkGravado();
        $this->assertNotNull($link);
        $this->assertSame($gerado->expira->getTimestamp(), $link->expires);
        $this->assertFalse($link->permite_nova_senha);
        // O banco não tem o token, só o hash.
        $linha = $this->links()->getConnection()
            ->execute('SELECT * FROM links_recuperacao_administrador')->fetchAll('assoc');
        $this->assertStringNotContainsString($gerado->token, (string)json_encode($linha));
        $this->assertSame(hash('sha256', $gerado->token), $link->token_hash);
        $this->assertNotNull($this->links()->validarHash($link->token_hash));
    }

    /**
     * Quem estende o core escolhe a validade e a permissão.
     *
     * @return void
     */
    public function testValidadeESenhaNovaEscolhidas(): void
    {
        DateTime::setTestNow('2026-12-29 10:00:00');

        $gerado = $this->recuperacao->gerarLink(
            $this->administrador(),
            permiteNovaSenha: true,
            validadeSegundos: 86400,
        );

        $hash = LinksRecuperacaoAdministradorTable::hash($gerado->token);
        $this->assertTrue($this->links()->validarHash($hash)?->permite_nova_senha);
        DateTime::setTestNow('2026-12-30 09:59:59');
        $this->assertNotNull($this->links()->validarHash($hash));
        DateTime::setTestNow('2026-12-30 10:00:00');
        $this->assertNull($this->links()->validarHash($hash));
    }

    /**
     * Mudar o fuso da instalação não estica nem encurta o prazo.
     *
     * @return void
     */
    public function testValidadeNaoMudaComOFuso(): void
    {
        $fuso = date_default_timezone_get();
        try {
            date_default_timezone_set('America/Sao_Paulo');
            $hash = LinksRecuperacaoAdministradorTable::hash($this->gerarToken());
            $agora = time();
            foreach (['Pacific/Kiritimati', 'Pacific/Pago_Pago'] as $outro) {
                date_default_timezone_set($outro);
                DateTime::setTestNow(DateTime::createFromTimestamp($agora + 3500));
                $this->assertNotNull($this->links()->validarHash($hash), $outro);
                DateTime::setTestNow(DateTime::createFromTimestamp($agora + 3700));
                $this->assertNull($this->links()->validarHash($hash), $outro);
            }
        } finally {
            date_default_timezone_set($fuso);
        }
    }

    /**
     * Gerar outro link apaga o anterior, e o banco não aceita dois do mesmo usuário.
     *
     * @return void
     */
    public function testUmLinkPorAdministrador(): void
    {
        $primeiro = $this->gerarToken();
        $segundo = $this->gerarToken();

        $this->assertNull($this->links()->validarHash(LinksRecuperacaoAdministradorTable::hash($primeiro)));
        $this->assertNotNull($this->links()->validarHash(LinksRecuperacaoAdministradorTable::hash($segundo)));
        $this->assertSame(1, $this->links()->find()->count());

        $this->expectException(QueryException::class);
        $this->links()->getConnection()->insert('links_recuperacao_administrador', [
            'user_id' => 1,
            'token_hash' => str_repeat('a', 64),
            'expires' => time() + 60,
        ]);
    }

    /**
     * O link de um administrador não mexe no de outro.
     *
     * @return void
     */
    public function testCadaAdministradorComOSeuLink(): void
    {
        $outro = $this->criarUsuario('outro@example.com', root: true);
        $hash = LinksRecuperacaoAdministradorTable::hash($this->recuperacao->gerarLink($outro)->token);

        $this->gerarToken();
        $this->assertTrue($this->recuperacao->cancelar($this->administrador()));

        $this->assertSame($outro->id, $this->links()->validarHash($hash)?->user->id);
    }

    /**
     * @return void
     */
    public function testLoginDepoisDeGeradoAnula(): void
    {
        // O login anterior ao link não conta, mesmo no intervalo de agora.
        $this->entrarComOCelular();
        $hash = LinksRecuperacaoAdministradorTable::hash($this->gerarToken());
        $this->assertNotNull($this->links()->validarHash($hash));

        $passo = (int)$this->administrador()->tfa_ultimo_passo;
        $this->assertTrue($this->users()->gastarCodigo2fa(1, $passo + 1));

        $this->assertNull($this->links()->validarHash($hash));
    }

    /**
     * @return void
     */
    public function testTrocaOEmail(): void
    {
        $recuperacoes = $this->fetchTable(RecuperacoesSenhaTable::class);
        $recuperacoes->criarToken($this->administrador());

        $gerado = $this->recuperacao->gerarLink($this->administrador(), ' Novo@Example.com ');

        $this->assertSame('novo@example.com', $gerado->administrador->email);
        $this->assertSame('novo@example.com', $this->administrador()->email);
        // O link de recuperação de senha tinha ido para o e-mail antigo.
        $this->assertSame(0, $recuperacoes->find()->count());
    }

    /**
     * @param string $email
     * @param string $mensagem
     * @return void
     */
    #[DataProvider('emailsRecusados')]
    public function testEmailNovoRecusado(string $email, string $mensagem): void
    {
        $this->criarUsuario();

        try {
            $this->recuperacao->gerarLink($this->administrador(), $email);
            $this->fail('O e-mail foi aceito.');
        } catch (RecuperacaoAdministradorException $ex) {
            $this->assertStringContainsString($mensagem, $ex->getMessage());
        }
        $this->assertSame(self::EMAIL, $this->administrador()->email);
        $this->assertNull($this->linkGravado());
        $this->assertSame([], $this->logsSeguranca());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function emailsRecusados(): array
    {
        return [
            'inválido' => ['novo', 'não é válido'],
            'vazio' => ['', 'não é válido'],
            'grande demais' => [str_repeat('a', 60) . '@' . str_repeat('b', 45) . '.com', 'não é válido'],
            'de outro usuário' => ['Comum@example.com', 'já é de outro usuário'],
            'o mesmo' => ['Usuario.Fixture@example.com', 'igual ao atual'],
        ];
    }

    /**
     * @return void
     */
    public function testQualAdministrador(): void
    {
        $this->assertSame(1, $this->recuperacao->administrador()->id);
        $this->assertSame(1, $this->recuperacao->administrador(' Usuario.Fixture@example.com')->id);

        $comum = $this->criarUsuario();
        $this->assertSame(1, $this->recuperacao->administrador()->id);
        $this->assertAdministradorRecusado('tela Usuários', $comum->email);
        $this->assertAdministradorRecusado('Não há um usuário com esse e-mail', 'ninguem@example.com');

        $outro = $this->criarUsuario('outro@example.com', root: true);
        $this->assertAdministradorRecusado('Há mais de um administrador');
        $this->assertSame($outro->id, $this->recuperacao->administrador('outro@example.com')->id);
    }

    /**
     * @return void
     */
    public function testSemAdministradorOuSemConfiguracaoInicial(): void
    {
        $this->users()->updateAll(['root' => false], ['id' => 1]);
        $this->assertAdministradorRecusado('Não há um administrador');

        $this->users()->updateAll(['root' => true, 'tfa_ativo' => false], ['id' => 1]);
        $this->assertAdministradorRecusado('A configuração inicial ainda não terminou');
        $this->assertAdministradorRecusado('A configuração inicial ainda não terminou', self::EMAIL);

        $this->users()->deleteAll(['id' => 1]);
        $this->assertAdministradorRecusado('A configuração inicial ainda não terminou');
    }

    /**
     * Quem deixou de ser administrador depois de lido não ganha um link.
     *
     * @return void
     */
    public function testRelidoNaHoraDeGerar(): void
    {
        $lido = $this->administrador();
        $this->users()->updateAll(['root' => false], ['id' => 1]);

        $this->expectException(RecuperacaoAdministradorException::class);
        $this->expectExceptionMessage('não é mais um administrador');
        $this->recuperacao->gerarLink($lido);
    }

    /**
     * @return void
     */
    public function testCancelar(): void
    {
        $this->assertFalse($this->recuperacao->cancelar($this->administrador()));
        $token = $this->gerarToken();

        $this->assertTrue($this->recuperacao->cancelar($this->administrador()));

        $this->assertNull($this->linkGravado());
        $this->assertNull($this->links()->validarHash(LinksRecuperacaoAdministradorTable::hash($token)));
    }

    /**
     * Na transação de quem chama: desfeita, não sobra o link, o e-mail trocado nem o evento.
     *
     * @return void
     */
    public function testDentroDaTransacaoDeQuemChama(): void
    {
        $conexao = $this->users()->getConnection();
        try {
            $conexao->transactional(function (): void {
                $this->recuperacao->gerarLink($this->administrador(), 'novo@example.com');
                throw new RuntimeException('quem chama desistiu');
            });
        } catch (RuntimeException $ex) {
            $this->assertSame('quem chama desistiu', $ex->getMessage());
        }
        $this->assertNull($this->linkGravado());
        $this->assertSame(self::EMAIL, $this->administrador()->email);
        $this->assertSame([], $this->logsSeguranca());

        // Não haver o que cancelar também não desfaz a transação de fora.
        $conexao->transactional(function (): bool {
            $this->assertFalse($this->recuperacao->cancelar($this->administrador()));
            $this->recuperacao->gerarLink($this->administrador());
            $this->assertSame([], $this->logsSeguranca());

            return true;
        });
        $this->assertNotNull($this->linkGravado());
        $this->assertCount(1, $this->logsSeguranca());
    }

    /**
     * O evento e a trilha dizem o que houve, sem dado pessoal nem o token.
     *
     * @return void
     */
    public function testRegistros(): void
    {
        $gerado = $this->recuperacao->gerarLink($this->administrador(), 'novo@example.com', true);
        $this->recuperacao->cancelar($this->administrador());

        $linha = $this->logSeguranca(Seguranca::RECUPERACAO_ADMINISTRADOR_LINK);
        $this->assertSame('warning', $linha['nivel']);
        $this->assertSame(1, $linha['contexto']['conta_id']);
        $this->assertTrue($linha['contexto']['email_trocado']);
        $this->assertTrue($linha['contexto']['permite_nova_senha']);

        $auditorias = $this->fetchTable(AuditoriasTable::class)->find()->orderByAsc('id')->all();
        $this->assertSame(
            [
                'user/recuperacao_administrador',
                'recuperacao_administrador/geracao',
                'recuperacao_administrador/cancelamento',
            ],
            $auditorias->map(fn($linha): string => $linha->contexto . '/' . $linha->acao)->toList(),
        );
        $gravado = json_encode([$this->logsSeguranca(), $auditorias->toList()], JSON_THROW_ON_ERROR);
        foreach (['example.com', $gerado->token, hash('sha256', $gerado->token)] as $reservado) {
            $this->assertStringNotContainsString($reservado, $gravado);
        }
    }

    /**
     * @param string $mensagem
     * @param string|null $email
     * @return void
     */
    private function assertAdministradorRecusado(string $mensagem, ?string $email = null): void
    {
        try {
            $this->recuperacao->administrador($email);
            $this->fail('O administrador foi aceito.');
        } catch (RecuperacaoAdministradorException $ex) {
            $this->assertStringContainsString($mensagem, $ex->getMessage());
        }
    }
}
