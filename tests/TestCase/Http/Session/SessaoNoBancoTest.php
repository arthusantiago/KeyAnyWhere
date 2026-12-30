<?php
declare(strict_types=1);

namespace App\Test\TestCase\Http\Session;

use App\Http\Session\SessaoNoBanco;
use App\Middleware\SessionsKawMiddleware;
use Authentication\Identity;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\Http\Session\DatabaseSession;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A sessão no banco com requisições ao mesmo tempo. Cada SessaoNoBanco é uma requisição, chamado na
 * ordem do PHP (`validateId()`, `read()` e, no fim, `write()`); o conteúdo é o do
 * `session.serialize_handler` `php`, com a hora do acesso que o CakePHP grava em todo pedido.
 *
 * O id é 'cli' porque é o único que o SessionsKawMiddleware vê nos testes.
 *
 * @link \App\Http\Session\SessaoNoBanco
 */
class SessaoNoBancoTest extends TestCase
{
    private const ID = 'cli';

    private const VALIDADE = 14400;

    private const LOGIN = 'Auth|s:7:"usuario";';

    private const MENSAGEM = 'Flash|a:1:{s:5:"flash";s:13:"Salvo (ação)";}';

    /**
     * @var array<string>
     */
    protected array $fixtures = ['app.Users', 'app.Sessions'];

    private Table $sessoes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sessoes = $this->getTableLocator()->get('Sessions');
        DateTime::setTestNow('2026-12-30 10:00:00');
        $this->login();
    }

    protected function tearDown(): void
    {
        DateTime::setTestNow();
        parent::tearDown();
    }

    public function testQuemSoLeuNaoApagaAMensagemDeOutra(): void
    {
        $lenta = $this->requisicao();

        DateTime::setTestNow('2026-12-30 10:00:02');
        $this->requisicao()->write(self::ID, $this->conteudo(self::LOGIN . self::MENSAGEM));
        $this->assertTrue($lenta->write(self::ID, $this->conteudo(self::LOGIN)));

        $this->assertSame($this->conteudo(self::LOGIN . self::MENSAGEM), $this->gravado());
    }

    public function testQuemSoLeuRenovaAValidadeEAHoraDoAcesso(): void
    {
        DateTime::setTestNow('2026-12-30 15:00:00');
        $this->requisicao()->write(self::ID, $this->conteudo(self::LOGIN));

        $registro = $this->sessoes->get(self::ID);
        $this->assertSame(DateTime::now()->getTimestamp() + self::VALIDADE, $registro->get('expires'));
        $this->assertSame('2026-12-30 15:00:00', $registro->get('modified')->format('Y-m-d H:i:s'));
        // A hora que o CakePHP compara com o tempo máximo parado (Session::_timedOut()).
        $this->assertSame($this->conteudo(self::LOGIN), $this->gravado());
    }

    /**
     * Com o conteúdo idêntico ao lido, o PHP chama o updateTimestamp() no lugar do write().
     */
    public function testConteudoIdenticoTambemRenovaAValidade(): void
    {
        $requisicao = $this->requisicao();
        $this->sessoes->updateAll(['expires' => 1], ['id' => self::ID]);

        $this->assertTrue($requisicao->updateTimestamp(self::ID, $this->conteudo(self::LOGIN)));

        $this->assertSame(DateTime::now()->getTimestamp() + self::VALIDADE, $this->sessoes->get(self::ID)->get('expires'));
    }

    public function testQuemMudouGrava(): void
    {
        DateTime::setTestNow('2026-12-30 11:00:00');
        $this->requisicao()->write(self::ID, $this->conteudo(self::LOGIN . self::MENSAGEM));

        $this->assertSame($this->conteudo(self::LOGIN . self::MENSAGEM), $this->gravado());
        $registro = $this->sessoes->get(self::ID);
        $this->assertSame(DateTime::now()->getTimestamp() + self::VALIDADE, $registro->get('expires'));
    }

    /**
     * @param string $conteudo O que a requisição em andamento grava no fim.
     */
    #[DataProvider('conteudosDoFim')]
    public function testSessaoEncerradaPorOutraNaoERecriada(string $conteudo): void
    {
        $emAndamento = $this->requisicao();
        $this->requisicao()->destroy(self::ID);

        $this->assertTrue($emAndamento->write(self::ID, $this->conteudo($conteudo)));

        $this->assertFalse($this->sessoes->exists(['id' => self::ID]));
    }

    /**
     * O SessionsKawMiddleware da requisição em andamento não acha o registro e cria outro, só com o
     * usuário: ele sai no fim, e não vira uma sessão com o login nem um dispositivo na lista.
     */
    #[DataProvider('conteudosDoFim')]
    public function testRegistroQueOMiddlewareCriaDepoisDoEncerramentoSai(string $conteudo): void
    {
        $emAndamento = $this->requisicao();
        $this->requisicao()->destroy(self::ID);
        $this->passarPeloMiddleware();
        $this->assertSame(1, $this->sessoes->get(self::ID)->get('user_id'));

        $emAndamento->write(self::ID, $this->conteudo($conteudo));

        $this->assertFalse($this->sessoes->exists(['id' => self::ID]));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function conteudosDoFim(): array
    {
        return ['só leu a sessão' => [self::LOGIN], 'mudou a sessão' => [self::LOGIN . self::MENSAGEM]];
    }

    /**
     * O id do cookie só vale com a sessão gravada: sem isto, o cookie antigo recriaria o registro da
     * sessão encerrada, e a requisição em andamento gravaria o login nele.
     */
    public function testIdSoValeComASessaoGravada(): void
    {
        $this->assertTrue((new SessaoNoBanco(['model' => 'Sessions']))->validateId(self::ID));
        $this->assertFalse((new SessaoNoBanco(['model' => 'Sessions']))->validateId('escolhido-por-outro'));

        $this->sessoes->updateAll(['data' => null, 'expires' => null], ['id' => self::ID]);
        $this->assertFalse((new SessaoNoBanco(['model' => 'Sessions']))->validateId(self::ID), 'o registro do middleware, ainda sem conteúdo');
    }

    /**
     * Encerrada entre a conferência do id e a leitura: a requisição segue com o que leu, e não como
     * uma sessão nova com o id antigo, que seria gravada.
     */
    public function testEncerradaEntreAConferenciaDoIdEALeitura(): void
    {
        $requisicao = (new SessaoNoBanco(['model' => 'Sessions']))->setTimeout(self::VALIDADE);
        $this->assertTrue($requisicao->validateId(self::ID));
        $this->requisicao()->destroy(self::ID);

        $this->assertSame($this->conteudo(self::LOGIN), $requisicao->read(self::ID));
        $requisicao->write(self::ID, $this->conteudo(self::LOGIN . self::MENSAGEM));

        $this->assertFalse($this->sessoes->exists(['id' => self::ID]));
    }

    /**
     * Fechada e aberta de novo na mesma requisição (`Session::close()` antes de uma parte demorada).
     */
    public function testReabertaNaMesmaRequisicaoLeDeNovo(): void
    {
        $requisicao = $this->requisicao();
        $requisicao->write(self::ID, $this->conteudo(self::LOGIN . self::MENSAGEM));

        $this->assertSame($this->conteudo(self::LOGIN . self::MENSAGEM), $requisicao->read(self::ID));
    }

    /**
     * A sessão nova e a que o login regenera: o PHP lê o id novo, que ainda não existe, antes de gravar.
     */
    public function testSessaoNovaEGravada(): void
    {
        $requisicao = $this->requisicao();
        $this->assertSame('', $requisicao->read('sessao-nova'));

        $this->assertTrue($requisicao->write('sessao-nova', $this->conteudo('')));

        $this->assertTrue((new SessaoNoBanco(['model' => 'Sessions']))->validateId('sessao-nova'));
    }

    /**
     * No login, o SessionsKawMiddleware cria o registro do id novo antes de o PHP gravar a sessão nele.
     */
    public function testLoginCompletaORegistroQueOMiddlewareCriou(): void
    {
        $this->sessoes->deleteAll([]);
        $login = new SessaoNoBanco(['model' => 'Sessions']);
        $this->assertSame('', $login->read(self::ID));
        $this->passarPeloMiddleware();

        $login->write(self::ID, $this->conteudo(self::LOGIN));

        $this->assertStringEndsWith(self::LOGIN, $this->gravado());
        $this->assertSame(1, $this->sessoes->get(self::ID)->get('user_id'));
    }

    /**
     * As sessões gravadas pelo DatabaseSession continuam valendo: a troca do handler não desloga ninguém.
     */
    public function testSessaoGravadaPeloHandlerAntigoContinuaValendo(): void
    {
        $this->sessoes->deleteAll([]);
        $antigo = (new DatabaseSession(['model' => 'Sessions']))->setTimeout(self::VALIDADE);
        $antigo->write(self::ID, $this->conteudo(self::LOGIN));

        $this->assertTrue((new SessaoNoBanco(['model' => 'Sessions']))->validateId(self::ID));
        $this->assertStringEndsWith(self::LOGIN, $this->gravado());
    }

    public function testASessaoDoSistemaUsaEsteHandler(): void
    {
        $sessao = Session::create((array)Configure::read('Session'));

        $this->assertInstanceOf(SessaoNoBanco::class, $sessao->engine());
        $this->assertSame(self::VALIDADE, (int)ini_get('session.gc_maxlifetime'), 'a validade é o Session.timeout');
    }

    private function login(): void
    {
        $requisicao = (new SessaoNoBanco(['model' => 'Sessions']))->setTimeout(self::VALIDADE);
        $requisicao->read(self::ID);
        $requisicao->write(self::ID, $this->conteudo(self::LOGIN));
    }

    /**
     * Uma requisição com o cookie da sessão, que acabou de abri-la.
     */
    private function requisicao(): SessaoNoBanco
    {
        $requisicao = (new SessaoNoBanco(['model' => 'Sessions']))->setTimeout(self::VALIDADE);
        $this->assertTrue($requisicao->validateId(self::ID));
        $requisicao->read(self::ID);

        return $requisicao;
    }

    private function gravado(): string
    {
        return (new SessaoNoBanco(['model' => 'Sessions']))->setTimeout(self::VALIDADE)->read(self::ID);
    }

    private function conteudo(string $dados): string
    {
        return sprintf('Config|a:1:{s:4:"time";i:%d;}', DateTime::now()->getTimestamp()) . $dados;
    }

    private function passarPeloMiddleware(): void
    {
        $request = (new ServerRequest(['session' => new Session()]))
            ->withAttribute('identity', new Identity($this->getTableLocator()->get('Users')->get(1)));
        (new SessionsKawMiddleware())->process($request, new class implements RequestHandlerInterface {
            /**
             * @param \Psr\Http\Message\ServerRequestInterface $request
             * @return \Psr\Http\Message\ResponseInterface
             */
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        });
    }
}
