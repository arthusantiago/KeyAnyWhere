<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\Entrada;
use App\Service\VerificadorSenhaInseguraInterface;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use function Cake\Core\h;

/**
 * App\Controller\EntradasController Test Case
 *
 * @uses \App\Controller\EntradasController
 */
class EntradasControllerTest extends TestCase
{
    use IntegrationTestTrait;
    use CsrfTestTrait;
    use AuthenticatedTestTrait;
    use OutraPessoaExcluiTrait;

    /**
     * Fixtures
     *
     * @var array
     */
    protected array $fixtures = [
        'app.Entradas',
        'app.Categorias',
        'app.Users',
        'app.InsecurePasswords',
        'app.Auditorias',
    ];

    /**
     * Gera um valor aleatório para uso como senha nos testes (não é um segredo real,
     * apenas evita ter no código-fonte uma string estática com "cara" de senha).
     *
     * @return string
     */
    private static function gerarSenhaDeTeste(): string
    {
        return 'Aa1!' . bin2hex(random_bytes(8));
    }

    /**
     * Test add method - GET request without auth should redirect to login
     *
     * @return void
     * @uses \App\Controller\EntradasController::add()
     */
    public function testAdd(): void
    {
        $this->get('/entradas/add');
        // Routes are protected, should return 401 (Unauthorized) or 302 (Redirect)
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * Test add method - POST request without auth should redirect to login
     *
     * @return void
     */
    public function testAddPostRequestRequiresAuthentication(): void
    {
        $this->post('/entradas/add', [
            'titulo' => 'Test entrada',
            'categoria_id' => 1,
        ]);
        // Routes are protected, should return 401 (Unauthorized) or 302 (Redirect)
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * Test edit method - requires authentication
     *
     * @return void
     * @uses \App\Controller\EntradasController::edit()
     */
    public function testEdit(): void
    {
        $this->get('/entradas/edit/1');
        // Routes are protected, should return 401 (Unauthorized) or 302 (Redirect)
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * Test edit method - POST request without auth
     *
     * @return void
     */
    public function testEditPostRequestRequiresAuthentication(): void
    {
        $this->post('/entradas/edit/1', [
            'titulo' => 'Updated entrada',
        ]);
        // Routes are protected
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * Test delete method - requires authentication
     *
     * @return void
     * @uses \App\Controller\EntradasController::delete()
     */
    public function testDelete(): void
    {
        $this->post('/entradas/delete', ['id' => '1']);
        // Routes are protected, should return 401 (Unauthorized) or 302 (Redirect)
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * Test delete method - DELETE request without auth
     *
     * @return void
     */
    public function testDeleteRequiresPostOrDelete(): void
    {
        $this->delete('/entradas/delete/1', []);
        // Routes are protected
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * Um POST autenticado com dados válidos deve criar a entrada no banco.
     *
     * @return void
     */
    public function testAddPersisteNovaEntrada(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/add', [
            'titulo' => 'Nova Entrada',
            'username' => 'novo.usuario',
            'password' => self::gerarSenhaDeTeste(),
            'categoria_id' => 1,
            'anotacoes' => '',
        ]);

        $this->assertResponseSuccess();
        $entradas = $this->getTableLocator()->get('Entradas');
        $criada = $entradas->find()->orderByDesc('id')->first();
        $this->assertSame('Nova Entrada', $criada->tituloDescrip());
    }

    /**
     * Um POST autenticado com título vazio não deve criar a entrada (fica na tela com erro).
     *
     * @return void
     */
    public function testAddComTituloVazioNaoCriaEntrada(): void
    {
        $this->loginAsUser();
        $entradas = $this->getTableLocator()->get('Entradas');
        $totalAntes = $entradas->find()->count();

        $this->post('/entradas/add', [
            'titulo' => '',
            'username' => 'novo.usuario',
            'password' => self::gerarSenhaDeTeste(),
            'categoria_id' => 1,
            'anotacoes' => '',
        ]);

        $this->assertResponseOk();
        $this->assertSame($totalAntes, $entradas->find()->count());
    }

    /**
     * Um POST autenticado em edit deve persistir a alteração do título no banco.
     *
     * @return void
     */
    public function testEditPersisteAlteracao(): void
    {
        $this->loginAsUser();
        $entradas = $this->getTableLocator()->get('Entradas');
        $original = $entradas->get(1);

        $this->post('/entradas/edit/1', [
            'titulo' => 'Título Atualizado',
            'username' => $original->usernameDescrip(),
            'password' => $original->passwordDescrip(),
            'categoria_id' => $original->categoria_id,
            'anotacoes' => $original->anotacoes,
        ]);

        $this->assertResponseSuccess();
        $recarregada = $entradas->get(1);
        $this->assertSame('Título Atualizado', $recarregada->tituloDescrip());
    }

    /**
     * Um POST autenticado em edit com título vazio não deve alterar a entrada (fica com o erro).
     *
     * @return void
     */
    public function testEditComTituloVazioNaoAlteraEntrada(): void
    {
        $this->loginAsUser();
        $entradas = $this->getTableLocator()->get('Entradas');
        $original = $entradas->get(1);
        $tituloOriginal = $original->tituloDescrip();

        $this->post('/entradas/edit/1', [
            'titulo' => '',
            'username' => $original->usernameDescrip(),
            'password' => $original->passwordDescrip(),
            'categoria_id' => $original->categoria_id,
            'anotacoes' => $original->anotacoes,
        ]);

        $this->assertResponseSuccess();
        $recarregada = $entradas->get(1);
        $this->assertSame($tituloOriginal, $recarregada->tituloDescrip());
    }

    /**
     * Outra pessoa exclui a entrada entre a leitura e a gravação: a tela diz que nada foi salvo, a auditoria não
     * registra edição e a volta é para a listagem da categoria em que a entrada estava, não para a que foi escolhida.
     *
     * @return void
     */
    public function testEditDeEntradaExcluidaDuranteAEdicaoNaoDizQueSalvou(): void
    {
        $this->loginAsUser();
        $outraCategoria = $this->criaCategoria();
        $entradas = $this->getTableLocator()->get('Entradas');
        $entradas->getEventManager()->on('Model.beforeMarshal', function () use ($entradas): void {
            $entradas->deleteAll(['id' => 1]);
        });

        $this->post('/entradas/edit/1', $this->dadosDeEntrada($outraCategoria));

        $this->assertFlashMessage('Esta entrada foi excluída por outra pessoa. Nada foi salvo.');
        $this->assertFlashElement('flash/error');
        $this->assertRedirect(['controller' => 'Categorias', 'action' => 'listagemEntradas', 1]);
        $this->assertSame(0, $entradas->find()->count());
        $this->assertSame(0, $this->getTableLocator()->get('Auditorias')->find()->where(['contexto' => 'entrada'])->count());
    }

    /**
     * Outra pessoa está excluindo a categoria, com a entrada dentro, quando a edição é salva: ela espera, percebe
     * que a entrada foi junto e volta para a lista de categorias, porque a listagem desta não existe mais.
     *
     * @return void
     */
    public function testEditEsperaAExclusaoDaCategoriaENaoDizQueSalvou(): void
    {
        $this->loginAsUser();
        $terminar = $this->outraPessoaExclui('categorias', 1);

        $this->post('/entradas/edit/1', $this->dadosDeEntrada(1));

        $terminar();
        $this->assertFlashMessage('Esta entrada foi excluída por outra pessoa. Nada foi salvo.');
        $this->assertRedirect(['controller' => 'Categorias', 'action' => 'index']);
        $this->assertSame(0, $this->getTableLocator()->get('Auditorias')->find()->where(['contexto' => 'entrada'])->count());
    }

    /**
     * Mover a entrada para uma categoria que outra pessoa está excluindo: a mesma mensagem de quando a categoria
     * não existe, e a entrada continua onde estava.
     *
     * @return void
     */
    public function testEditParaCategoriaSendoExcluidaMostraErroDeValidacao(): void
    {
        $this->loginAsUser();
        $outraCategoria = $this->criaCategoria();
        $terminar = $this->outraPessoaExclui('categorias', $outraCategoria);

        $this->post('/entradas/edit/1', $this->dadosDeEntrada($outraCategoria));

        $terminar();
        $this->assertRedirect(['action' => 'edit', 1]);
        $this->assertFlashElement('flash/error');
        $this->assertSame(
            ['categoria_id' => ['_existsIn' => 'O valor do campo Categoria não foi encontrado em Categorias']],
            $_SESSION['Flash']['flash'][0]['params']['mensagens'],
        );
        $entrada = $this->getTableLocator()->get('Entradas')->get(1);
        $this->assertInstanceOf(Entrada::class, $entrada);
        $this->assertSame(1, $entrada->categoria_id);
        $this->assertSame('Entrada de Teste', $entrada->tituloDescrip());
        $this->assertSame(0, $this->getTableLocator()->get('Auditorias')->find()->where(['contexto' => 'entrada'])->count());
    }

    /**
     * Criar uma entrada numa categoria que outra pessoa está excluindo: a mensagem de validação, com o que foi
     * digitado de volta no formulário, menos a senha.
     *
     * @return void
     */
    public function testAddEmCategoriaSendoExcluidaMostraErroDeValidacao(): void
    {
        $this->loginAsUser();
        $outraCategoria = $this->criaCategoria();
        $dados = $this->dadosDeEntrada($outraCategoria);
        $terminar = $this->outraPessoaExclui('categorias', $outraCategoria);

        $this->post('/entradas/add', $dados);

        $terminar();
        $this->assertResponseOk();
        $this->assertResponseContains('O valor do campo Categoria não foi encontrado em Categorias');
        $this->assertFormularioComOQueFoiDigitado($dados);
        $this->assertSame(1, $this->getTableLocator()->get('Entradas')->find()->count());
        $this->assertSame(0, $this->getTableLocator()->get('Auditorias')->find()->where(['contexto' => 'entrada'])->count());
    }

    /**
     * Os outros erros de validação também devolvem o que foi digitado, com a categoria escolhida. Um campo que não
     * veio como texto volta vazio.
     *
     * @return void
     */
    public function testAddComErroDeValidacaoMantemOQueFoiDigitado(): void
    {
        $this->loginAsUser();
        $dados = ['link' => 'sem-protocolo"><b>'] + $this->dadosDeEntrada(1);

        $this->post('/entradas/add', $dados);

        $this->assertResponseOk();
        $this->assertFormularioComOQueFoiDigitado($dados);
        $this->assertResponseRegExp('/<option value="1" selected>/');

        $this->post('/entradas/add', ['titulo' => ['x']] + $dados);
        $this->assertResponseOk();
        $this->assertResponseRegExp('/name="titulo"[^>]* value=""/');
    }

    /**
     * @param array<string, mixed> $dados O que foi enviado.
     * @return void
     */
    private function assertFormularioComOQueFoiDigitado(array $dados): void
    {
        foreach (['titulo', 'username', 'link'] as $campo) {
            $valor = preg_quote(h($dados[$campo]), '/');
            $this->assertResponseRegExp('/name="' . $campo . '"[^>]* value="' . $valor . '"/');
        }
        $this->assertResponseContains('>' . h($dados['anotacoes']) . '</textarea>');
        $this->assertResponseNotContains($dados['password']);
    }

    /**
     * @param int $idCategoria
     * @return array<string, mixed>
     */
    private function dadosDeEntrada(int $idCategoria): array
    {
        return [
            'titulo' => 'Título & digitado',
            'username' => 'usuario.digitado',
            'password' => self::gerarSenhaDeTeste(),
            'link' => 'https://exemplo.com/digitado',
            'categoria_id' => $idCategoria,
            'anotacoes' => 'Anotações digitadas',
        ];
    }

    /**
     * @return int O id de uma categoria nova, sem entradas.
     */
    private function criaCategoria(): int
    {
        $categorias = $this->getTableLocator()->get('Categorias');

        return (int)$categorias->saveOrFail(
            $categorias->newEntity(['nome' => 'Outra categoria']),
            ['auditoria_acao' => false],
        )->get('id');
    }

    /**
     * Editar uma entrada inexistente deve retornar 404.
     *
     * @return void
     */
    public function testEditEntradaInexistenteRetorna404(): void
    {
        $this->loginAsUser();
        $this->get('/entradas/edit/9999');
        $this->assertResponseCode(404);
    }

    /**
     * Um POST autenticado em delete deve remover a entrada do banco.
     *
     * @return void
     */
    public function testDeleteRemoveEntradaDoBanco(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/delete', ['id' => 1]);

        $this->assertResponseSuccess();
        $entradas = $this->getTableLocator()->get('Entradas');
        $this->assertFalse($entradas->exists(['id' => 1]));
    }

    /**
     * clipboard não deve retornar dados sem autenticação — esse endpoint devolve
     * segredos descriptografados, então exigir autenticação aqui é crítico.
     *
     * @return void
     */
    public function testClipboardRequiresAuthentication(): void
    {
        $this->post('/entradas/clipboard', ['id' => 1, 'type' => 'password']);
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * clipboard deve retornar 400 quando os dados enviados são inválidos.
     *
     * @return void
     */
    public function testClipboardComDadosInvalidosRetorna400(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/clipboard', ['id' => 1, 'type' => 'algo-nao-permitido']);

        $this->assertResponseCode(400);
    }

    /**
     * clipboard deve retornar a senha descriptografada em JSON quando type=password.
     *
     * @return void
     */
    public function testClipboardRetornaPasswordDescriptografada(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/clipboard', ['id' => 1, 'type' => 'password']);

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('SenhaSuperSecreta123!', $body['data']);
    }

    /**
     * clipboard deve retornar o username descriptografado em JSON quando type=user.
     *
     * @return void
     */
    public function testClipboardRetornaUsernameDescriptografado(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/clipboard', ['id' => 1, 'type' => 'user']);

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('usuario.teste', $body['data']);
    }

    /**
     * Entrada sem usuário/senha cadastrado: clipboard responde 200 com `data` vazio (não um erro). O
     * webroot/js/buscaConteudo.js trata a string vazia como "dado não cadastrado".
     *
     * @return void
     */
    public function testClipboardDeDadoNaoCadastradoRetornaStringVazia(): void
    {
        $entradas = $this->getTableLocator()->get('Entradas');
        $entrada = $entradas->get(1);
        $entrada->patch(['username' => '', 'password' => '']);
        $entradas->saveOrFail($entrada, ['auditoria_acao' => false]);

        $this->loginAsUser();
        foreach (['user', 'password'] as $tipo) {
            $this->post('/entradas/clipboard', ['id' => 1, 'type' => $tipo]);

            $this->assertResponseOk();
            $body = json_decode($this->_getBodyAsString(), true);
            $this->assertSame('', $body['data'], $tipo);
        }
    }

    /**
     * busca não deve funcionar sem autenticação.
     *
     * @return void
     */
    public function testBuscaRequiresAuthentication(): void
    {
        $this->post('/entradas/busca', ['stringBusca' => 'entrada']);
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * busca deve retornar 400 quando a string de busca não é informada.
     *
     * @return void
     */
    public function testBuscaSemStringBuscaRetorna400(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/busca', []);

        $this->assertResponseCode(400);
    }

    /**
     * busca deve localizar, por substring do título descriptografado, a entrada da fixture.
     * Retorna JSON puro (não HTML) — o cliente monta a lista via DOM, nunca innerHTML,
     * para não expor um sink de DOM XSS client-side.
     *
     * @return void
     */
    public function testBuscaLocalizaEntradaPorTitulo(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/busca', ['stringBusca' => 'entrada de teste']);

        $this->assertResponseOk();
        $resultado = json_decode((string)$this->_response->getBody(), true);
        $this->assertCount(1, $resultado);
        $this->assertSame('Entrada de Teste', $resultado[0]['titulo']);
        $this->assertArrayHasKey('url', $resultado[0]);
    }

    /**
     * busca não deve retornar nenhum resultado para um termo que não corresponde a nenhum título.
     *
     * @return void
     */
    public function testBuscaNaoLocalizaTermoInexistente(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/busca', ['stringBusca' => 'termo-que-nao-existe-em-nada']);

        $this->assertResponseOk();
        $resultado = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame([], $resultado);
    }

    /**
     * senhaInsegura não deve funcionar sem autenticação.
     *
     * @return void
     */
    public function testSenhaInseguraRequiresAuthentication(): void
    {
        $this->post('/entradas/senha-insegura', ['password' => '123456']);
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * senhaInsegura deve retornar 400 quando a senha não é informada.
     *
     * @return void
     */
    public function testSenhaInseguraSemPasswordRetorna400(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/senha-insegura', []);

        $this->assertResponseCode(400);
    }

    /**
     * senhaInsegura deve indicar 'localizado: true' para uma senha presente no catálogo.
     *
     * @return void
     */
    public function testSenhaInseguraIndicaSenhaPresenteNoCatalogo(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/senha-insegura', ['password' => '123456']);

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true);
        $this->assertTrue($body['localizado']);
    }

    /**
     * senhaInsegura deve indicar 'localizado: false' para uma senha ausente do catálogo.
     *
     * @return void
     */
    public function testSenhaInseguraIndicaSenhaAusenteDoCatalogo(): void
    {
        $this->loginAsUser();
        $this->post('/entradas/senha-insegura', ['password' => self::gerarSenhaDeTeste()]);

        $this->assertResponseOk();
        $body = json_decode((string)$this->_response->getBody(), true);
        $this->assertFalse($body['localizado']);
    }

    /**
     * O formulário de nova entrada já vem com a categoria do `?categoria=` escolhida; um valor que não é
     * número não chega à página (o controller o converte em inteiro).
     *
     * @return void
     */
    public function testAddComCategoriaNaUrl(): void
    {
        $this->loginAsUser();

        $this->get('/entradas/add?categoria=1');
        $this->assertResponseOk();
        $this->assertResponseContains('id="id-categoria-selecionada" value="1"');
        $this->assertMatchesRegularExpression('/<option value="1"\s+selected>/', (string)$this->_response?->getBody());

        $this->get('/entradas/add?categoria=' . rawurlencode('"><script>alert(1)</script>'));
        $this->assertResponseOk();
        $this->assertResponseNotContains('<script>alert(1)</script>');
        $this->assertResponseContains('id="id-categoria-selecionada" value="0"');
    }

    /**
     * A verificação usa a implementação de VerificadorSenhaInseguraInterface do container, que um plugin
     * pode trocar.
     *
     * @return void
     */
    public function testSenhaInseguraUsaOVerificadorDoContainer(): void
    {
        $comprometida = self::gerarSenhaDeTeste();
        $this->mockService(VerificadorSenhaInseguraInterface::class, function () use ($comprometida) {
            return new class ($comprometida) implements VerificadorSenhaInseguraInterface {
                public function __construct(private string $comprometida)
                {
                }

                public function estaComprometida(string $senha): bool
                {
                    return $senha === $this->comprometida;
                }
            };
        });
        $this->loginAsUser();

        $this->post('/entradas/senha-insegura', ['password' => $comprometida]);
        $this->assertTrue(json_decode((string)$this->_response?->getBody(), true)['localizado']);

        // O que está no catálogo local deixa de valer com o verificador trocado
        $this->post('/entradas/senha-insegura', ['password' => self::gerarSenhaDeTeste()]);
        $this->assertFalse(json_decode((string)$this->_response?->getBody(), true)['localizado']);
    }

    /**
     * Estraga o texto cifrado de campos da entrada 1, direto no banco (como um registro corrompido ou
     * cifrado com outra chave).
     *
     * @param array<string> $campos
     * @return void
     */
    private function corrompeEntrada(array $campos): void
    {
        $this->getTableLocator()->get('Entradas')
            ->updateAll(array_fill_keys($campos, str_repeat('ab', 60)), ['id' => 1]);
    }

    /**
     * Campos da entrada que a edição não pode abrir quando estão ilegíveis.
     *
     * @return array<string, array{string}>
     */
    public static function camposCriptografadosProvider(): array
    {
        return [
            'titulo' => ['titulo'],
            'username' => ['username'],
            'password' => ['password'],
            'link' => ['link'],
            'anotacoes' => ['anotacoes'],
        ];
    }

    /**
     * Um dado ilegível não pode aparecer no formulário: quem salvasse a tela gravaria a mensagem de erro por
     * cima dele. A edição não abre e explica o motivo.
     *
     * @param string $campo
     * @return void
     */
    #[DataProvider('camposCriptografadosProvider')]
    public function testEditComDadoIlegivelNaoAbreOFormulario(string $campo): void
    {
        $this->corrompeEntrada([$campo]);
        $this->loginAsUser();

        $this->get('/entradas/edit/1');

        $this->assertRedirect(['controller' => 'Categorias', 'action' => 'listagemEntradas', 1]);
        $this->assertFlashMessageAt(0, 'Não foi possível ler os dados guardados, e por isso a edição não abriu. '
            . 'Nada foi alterado. Avise o administrador do sistema.');
    }

    /**
     * O POST também é recusado: nenhum campo da entrada muda, nem os legíveis.
     *
     * @return void
     */
    public function testEditComDadoIlegivelNaoGravaNada(): void
    {
        $this->corrompeEntrada(['password']);
        $entradas = $this->getTableLocator()->get('Entradas');
        $antes = $entradas->get(1)->toArray() + ['password' => $entradas->get(1)->get('password')];
        $this->loginAsUser();

        $this->post('/entradas/edit/1', [
            'titulo' => 'Outro título',
            'username' => 'usuario.teste',
            'password' => self::gerarSenhaDeTeste(),
            'link' => 'https://exemplo.com',
            'anotacoes' => 'x',
            'categoria_id' => 1,
        ]);

        $this->assertRedirect(['controller' => 'Categorias', 'action' => 'listagemEntradas', 1]);
        $depois = $entradas->get(1);
        $this->assertEquals($antes, $depois->toArray() + ['password' => $depois->get('password')]);
    }

    /**
     * O clipboard não devolve a mensagem de erro como se fosse a senha.
     *
     * @return void
     */
    public function testClipboardDeDadoIlegivelRetorna422(): void
    {
        $this->corrompeEntrada(['password', 'username']);
        $this->loginAsUser();

        foreach (['user', 'password'] as $tipo) {
            $this->post('/entradas/clipboard', ['id' => 1, 'type' => $tipo]);

            $this->assertResponseCode(422, $tipo);
            $body = json_decode($this->_getBodyAsString(), true);
            $this->assertSame(['mensagem' => 'Não foi possível ler este dado. Avise o administrador do sistema.'], $body);
        }
    }

    /**
     * A busca pula o título ilegível em vez de falhar.
     *
     * @return void
     */
    public function testBuscaIgnoraTituloIlegivel(): void
    {
        $this->corrompeEntrada(['titulo']);
        $this->loginAsUser();

        $this->post('/entradas/busca', ['stringBusca' => 'ilegível']);

        $this->assertResponseOk();
        $this->assertSame([], json_decode($this->_getBodyAsString(), true));
    }

    /**
     * Uma entrada ilegível ainda pode ser excluída, e não impede a criação de outra na mesma categoria.
     *
     * @return void
     */
    public function testEntradaIlegivelNaoImpedeCriarNemExcluir(): void
    {
        $this->corrompeEntrada(['titulo', 'username', 'password', 'link', 'anotacoes']);
        $entradas = $this->getTableLocator()->get('Entradas');
        $this->loginAsUser();

        $this->post('/entradas/add', [
            'titulo' => 'Nova entrada',
            'username' => 'usuario',
            'password' => self::gerarSenhaDeTeste(),
            'link' => 'https://exemplo.com',
            'anotacoes' => '',
            'categoria_id' => 1,
        ]);
        $this->assertSame(2, $entradas->find()->count());

        $this->post('/entradas/delete', ['id' => 1]);
        $this->assertFalse($entradas->exists(['id' => 1]));
    }
}
