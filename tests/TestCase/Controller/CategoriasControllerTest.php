<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\Auditoria;
use App\Model\Entity\Categoria;
use Cake\I18n\I18n;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * App\Controller\CategoriasController Test Case
 *
 * @uses \App\Controller\CategoriasController
 */
class CategoriasControllerTest extends TestCase
{
    use IntegrationTestTrait;
    use CsrfTestTrait;
    use AuthenticatedTestTrait;

    /**
     * Fixtures
     *
     * @var array
     */
    protected array $fixtures = [
        'app.Categorias',
        'app.Entradas',
        'app.Users',
        'app.Auditorias',
    ];

    /**
     * Test index method - requires authentication
     *
     * @return void
     */
    public function testIndexRequiresAuthentication(): void
    {
        $this->get('/categorias');
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * index deve listar as categorias existentes para um usuário autenticado.
     *
     * @return void
     */
    public function testIndexAsAuthenticatedUser(): void
    {
        $this->loginAsUser();
        $this->get('/categorias');
        $this->assertResponseOk();
    }

    /**
     * Test add method - GET request without auth should redirect to login
     *
     * @return void
     * @uses \App\Controller\CategoriasController::add()
     */
    public function testAddGetRequestRequiresAuthentication(): void
    {
        $this->get('/categorias/add');
        // Routes are protected, should return 401 (Unauthorized) during tests or 302 in production
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * Test add method - POST request without auth should redirect to login
     *
     * @return void
     */
    public function testAddPostRequestRequiresAuthentication(): void
    {
        $this->post('/categorias/add', ['nome' => 'Categoria Sem Autenticacao']);
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * Um POST autenticado com dados válidos deve criar a categoria no banco e redirecionar.
     *
     * @return void
     */
    public function testAddPersisteNovaCategoria(): void
    {
        $this->loginAsUser();
        $this->post('/categorias/add', ['nome' => 'Nova Categoria']);

        $this->assertResponseSuccess();
        $categorias = $this->getTableLocator()->get('Categorias');
        $criada = $categorias->find()->orderByDesc('id')->first();
        $this->assertSame('Nova Categoria', $criada->nomeDescrip());
    }

    /**
     * Um POST autenticado com nome vazio não deve criar a categoria (fica na tela com erro).
     *
     * @return void
     */
    public function testAddComNomeVazioNaoCriaCategoria(): void
    {
        $this->loginAsUser();
        $categorias = $this->getTableLocator()->get('Categorias');
        $totalAntes = $categorias->find()->count();

        $this->post('/categorias/add', ['nome' => '']);

        $this->assertResponseOk();
        $this->assertSame($totalAntes, $categorias->find()->count());
    }

    /**
     * Test edit method - GET request without auth should redirect to login
     *
     * @return void
     */
    public function testEditGetRequestRequiresAuthentication(): void
    {
        $this->get('/categorias/edit/1');
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * Test edit method - POST request without auth should redirect to login
     *
     * @return void
     */
    public function testEditPostRequestRequiresAuthentication(): void
    {
        $this->post('/categorias/edit/1', ['nome' => 'Alterada Sem Autenticacao']);
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * GET em edit, autenticado, deve renderizar o formulário com a categoria da fixture.
     *
     * @return void
     */
    public function testEditGetAsAuthenticatedUser(): void
    {
        $this->loginAsUser();
        $this->get('/categorias/edit/1');
        $this->assertResponseOk();
    }

    /**
     * Um POST autenticado em edit deve persistir a alteração do nome no banco.
     *
     * @return void
     */
    public function testEditPersisteAlteracao(): void
    {
        $this->loginAsUser();
        $this->post('/categorias/edit/1', ['nome' => 'Categoria Renomeada']);

        $this->assertResponseSuccess();
        $categorias = $this->getTableLocator()->get('Categorias');
        $recarregada = $categorias->get(1);
        $this->assertSame('Categoria Renomeada', $recarregada->nomeDescrip());
    }

    /**
     * Um POST autenticado em edit com nome vazio não deve alterar a categoria (fica com o erro).
     *
     * @return void
     */
    public function testEditComNomeVazioNaoAlteraCategoria(): void
    {
        $this->loginAsUser();
        $categorias = $this->getTableLocator()->get('Categorias');
        $nomeOriginal = $categorias->get(1)->nomeDescrip();

        $this->post('/categorias/edit/1', ['nome' => '']);

        $this->assertResponseSuccess();
        $recarregada = $categorias->get(1);
        $this->assertSame($nomeOriginal, $recarregada->nomeDescrip());
    }

    /**
     * Editar uma categoria inexistente deve retornar 404.
     *
     * @return void
     */
    public function testEditCategoriaInexistenteRetorna404(): void
    {
        $this->loginAsUser();
        $this->get('/categorias/edit/9999');
        $this->assertResponseCode(404);
    }

    /**
     * Test delete method - requires POST or DELETE
     *
     * @return void
     */
    public function testDeleteRequiresPostOrDelete(): void
    {
        $this->get('/categorias/delete/1');
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401, 405]));
    }

    /**
     * Test delete method - POST request without auth should redirect to login
     *
     * @return void
     */
    public function testDeletePostRequestRequiresAuthentication(): void
    {
        $this->post('/categorias/delete', ['id' => '1']);
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * Um POST autenticado em delete deve remover a categoria do banco.
     *
     * @return void
     */
    public function testDeleteRemoveCategoriaDoBanco(): void
    {
        $this->loginAsUser();
        $categorias = $this->getTableLocator()->get('Categorias');
        $entradas = $this->getTableLocator()->get('Entradas');
        // Remove a entrada dependente para não violar a FK ao excluir a categoria.
        $entradas->deleteAll(['categoria_id' => 1]);

        $this->post('/categorias/delete', ['id' => 1]);

        $this->assertResponseSuccess();
        $this->assertFalse($categorias->exists(['id' => 1]));
    }

    /**
     * Excluir uma categoria leva junto as entradas dela, e só as dela.
     *
     * @return void
     */
    public function testDeleteApagaAsEntradasDaCategoria(): void
    {
        $this->loginAsUser();
        $outra = $this->criaCategoriaComEntradas(1);
        $entradas = $this->getTableLocator()->get('Entradas');

        $this->post('/categorias/delete', ['id' => 1]);

        $this->assertResponseSuccess();
        $this->assertSame(0, $entradas->find()->where(['categoria_id' => 1])->count());
        $this->assertSame(1, $entradas->find()->where(['categoria_id' => $outra])->count());
    }

    /**
     * O botão de excluir leva ao modal quantas entradas serão excluídas com a categoria. Sem entradas não há aviso.
     *
     * @return void
     */
    public function testIndexAvisaQuantasEntradasSeraoExcluidas(): void
    {
        $this->loginAsUser();
        $comTres = $this->criaCategoriaComEntradas(3);
        $vazia = $this->criaCategoriaComEntradas(0);

        $this->get('/categorias');

        $this->assertResponseOk();
        $this->assertSame(
            '1 entrada desta categoria também será excluída, com a senha dela. Isso não pode ser desfeito.',
            $this->avisoDaExclusao(1),
        );
        $this->assertSame(
            '3 entradas desta categoria também serão excluídas, com as senhas delas. Isso não pode ser desfeito.',
            $this->avisoDaExclusao($comTres),
        );
        $this->assertNull($this->avisoDaExclusao($vazia));
    }

    /**
     * O aviso sai no idioma da instalação, no singular e no plural.
     *
     * @return void
     */
    public function testIndexAvisaEmEspanhol(): void
    {
        $this->loginAsUser();
        $comDuas = $this->criaCategoriaComEntradas(2);
        $idioma = I18n::getLocale();
        I18n::setLocale('es');

        try {
            $this->get('/categorias');
        } finally {
            I18n::setLocale($idioma);
        }

        $this->assertStringStartsWith('También se eliminará 1 entrada ', (string)$this->avisoDaExclusao(1));
        $this->assertStringStartsWith('También se eliminarán 2 entradas ', (string)$this->avisoDaExclusao($comDuas));
    }

    /**
     * O aviso é opcional: a exclusão de uma entrada usa o mesmo botão e o mesmo modal, sem ele.
     *
     * @return void
     */
    public function testListagemEntradasNaoTemAvisoNaExclusao(): void
    {
        $this->loginAsUser();

        $this->get('/categorias/listagem-entradas/1');

        $this->assertResponseContains('data-excluir-id="1"');
        $this->assertResponseNotContains('data-excluir-aviso');
    }

    /**
     * @param int $quantidade Quantas entradas a categoria terá.
     * @return int O id da categoria.
     */
    private function criaCategoriaComEntradas(int $quantidade): int
    {
        $categorias = $this->getTableLocator()->get('Categorias');
        $categoria = $categorias->saveOrFail($categorias->newEntity(['nome' => 'Categoria com ' . $quantidade]));
        $id = (int)$categoria->get('id');
        $entradas = $this->getTableLocator()->get('Entradas');
        for ($i = 1; $i <= $quantidade; $i++) {
            $entradas->saveOrFail($entradas->newEntity([
                'titulo' => 'Entrada ' . $i,
                'username' => 'usuario',
                'password' => 'Senha' . $i,
                'link' => '',
                'anotacoes' => '',
                'categoria_id' => $id,
            ]));
        }

        return $id;
    }

    /**
     * O aviso no botão de excluir da categoria, na última resposta.
     *
     * @param int $id O id da categoria.
     * @return string|null Nulo se o botão não tem aviso.
     */
    private function avisoDaExclusao(int $id): ?string
    {
        $botao = '/<a [^>]*data-excluir-id="' . $id . '"[^>]*>/';
        $this->assertMatchesRegularExpression($botao, $this->_getBodyAsString());
        preg_match($botao, $this->_getBodyAsString(), $tag);

        return preg_match('/data-excluir-aviso="([^"]*)"/', $tag[0] ?? '', $aviso) === 1
            ? html_entity_decode($aviso[1])
            : null;
    }

    /**
     * Test listagemEntradas method - requires authentication
     *
     * @return void
     */
    public function testListagemEntradasRequiresAuthentication(): void
    {
        $this->get('/categorias/listagem-entradas/1');
        $this->assertTrue(in_array($this->_response->getStatusCode(), [302, 401]));
    }

    /**
     * listagemEntradas deve listar, para um usuário autenticado, as entradas
     * pertencentes à categoria informada.
     *
     * @return void
     */
    public function testListagemEntradasListaEntradasDaCategoria(): void
    {
        $this->loginAsUser();
        $this->get('/categorias/listagem-entradas/1');

        $this->assertResponseOk();
        $this->assertResponseContains('Entrada de Teste');
    }

    /**
     * listagemEntradas de uma categoria inexistente deve retornar 404.
     *
     * @return void
     */
    public function testListagemEntradasCategoriaInexistenteRetorna404(): void
    {
        $this->loginAsUser();
        $this->get('/categorias/listagem-entradas/9999');
        $this->assertResponseCode(404);
    }

    /**
     * Test add method
     *
     * @return void
     * @uses \App\Controller\CategoriasController::add()
     */
    public function testAdd(): void
    {
        $this->testAddGetRequestRequiresAuthentication();
    }

    /**
     * add() chama reordenar() logo após o save de criação, o que resalva todas as
     * categorias (inclusive a recém-criada) para recalcular 'posicao'. Esse resave
     * não pode gerar um segundo registro de auditoria (uma 'edicao' logo após a
     * 'criacao') para a categoria criada.
     *
     * @return void
     */
    public function testAddNaoDuplicaRegistroDeAuditoria(): void
    {
        $this->loginAsUser();
        $this->post('/categorias/add', ['nome' => 'Categoria Sem Auditoria Duplicada']);

        $this->assertResponseSuccess();
        $categorias = $this->getTableLocator()->get('Categorias');
        $criada = $categorias->find()->orderByDesc('id')->first();
        $this->assertInstanceOf(Categoria::class, $criada, 'Categoria não foi criada.');

        $auditorias = $this->getTableLocator()->get('Auditorias');
        $registros = $auditorias->find()
            ->where(['contexto' => 'categoria', 'id_entidade' => $criada->id])
            ->all();

        $this->assertCount(1, $registros, 'A criação da categoria gerou mais de um registro de auditoria.');
        $registro = $registros->first();
        $this->assertInstanceOf(Auditoria::class, $registro);
        $this->assertSame('criacao', $registro->acao);
    }

    /**
     * Um nome de categoria ilegível não derruba as telas que o mostram (o menu aparece em todas) nem vira o
     * valor do formulário de edição.
     *
     * @return void
     */
    public function testCategoriaComNomeIlegivel(): void
    {
        $categorias = $this->getTableLocator()->get('Categorias');
        $ilegivel = str_repeat('ab', 60);
        $categorias->updateAll(['nome' => $ilegivel], ['id' => 1]);
        $this->loginAsUser();

        foreach (['/categorias', '/categorias/listagem-entradas/1', '/entradas/add', '/entradas/edit/1'] as $url) {
            $this->get($url);
            $this->assertResponseOk($url);
            $this->assertResponseContains('(dado ilegível)', $url);
        }

        $this->get('/categorias/edit/1');
        $this->assertRedirect(['action' => 'index']);

        $this->post('/categorias/edit/1', ['nome' => 'Nome novo']);
        $this->assertRedirect(['action' => 'index']);
        $this->assertSame($ilegivel, $categorias->get(1)->get('nome'));
    }

    /**
     * Entradas ilegíveis aparecem na listagem, marcadas e sem link; as ações continuam disponíveis.
     *
     * @return void
     */
    public function testListagemEntradasComDadoIlegivel(): void
    {
        $this->getTableLocator()->get('Entradas')
            ->updateAll(['titulo' => str_repeat('ab', 60), 'link' => str_repeat('ab', 60)], ['id' => 1]);
        $this->loginAsUser();

        $this->get('/categorias/listagem-entradas/1');

        $this->assertResponseOk();
        $this->assertResponseContains('<td>(dado ilegível)</td>');
        $this->assertResponseNotContains('descriptografar');
    }
}
