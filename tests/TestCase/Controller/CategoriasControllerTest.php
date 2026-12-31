<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\Auditoria;
use App\Model\Entity\Categoria;
use Cake\Database\Connection;
use Cake\Database\Exception\QueryException;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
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
    use OutraPessoaExcluiTrait;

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
     * Cada entrada apagada com a categoria tem na auditoria o mesmo registro que teria se fosse excluída sozinha
     * (usuário, IP e só os nomes dos campos), além do registro da categoria. A tela mostra o registro da entrada,
     * que não existe mais.
     *
     * @return void
     */
    public function testDeleteAuditaCadaEntradaDaCategoria(): void
    {
        $this->loginAsUser();
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '198.51.100.7']]);
        $idCategoria = $this->criaCategoriaComEntradas(3);
        $entradas = $this->getTableLocator()->get('Entradas');
        $ids = $entradas->find()->where(['categoria_id' => $idCategoria])->orderBy(['id'])->all()->extract('id')->toList();

        $this->post('/entradas/delete', ['id' => $ids[0]]);
        $this->post('/categorias/delete', ['id' => $idCategoria]);

        $this->assertFlashMessage('Excluído com sucesso');
        $sozinha = $this->exclusoesAuditadas('entrada', [$ids[0]]);
        $this->assertCount(1, $sozinha);
        $this->assertSame(1, $sozinha[0]->usuario_id);
        $this->assertSame('198.51.100.7', $sozinha[0]->ip_origem);
        $junto = $this->exclusoesAuditadas('entrada', [$ids[1], $ids[2]]);
        $this->assertCount(2, $junto);
        foreach ($junto as $registro) {
            $this->assertSame($sozinha[0]->usuario_id, $registro->usuario_id);
            $this->assertSame($sozinha[0]->ip_origem, $registro->ip_origem);
            $this->assertSame($sozinha[0]->alteracoes, $registro->alteracoes);
            $this->assertArrayHasKey('titulo', (array)$registro->alteracoes);
            foreach ((array)$registro->alteracoes as $valores) {
                $this->assertSame(['antes' => '', 'depois' => ''], $valores);
            }
        }
        $this->assertCount(1, $this->exclusoesAuditadas('categoria', [$idCategoria]));
        $this->assertCount(0, $this->exclusoesAuditadas('entrada', [1]), 'A entrada de outra categoria não foi excluída.');

        $this->get('/auditorias/view/' . $junto[0]->id);
        $this->assertResponseOk();
        $this->assertResponseContains('Exclusao');
        $this->assertResponseContains('<td>' . $ids[1] . '</td>');
        $this->get('/auditorias');
        $this->assertResponseOk();
    }

    /**
     * Se uma das entradas não pode ser excluída, nada é apagado, a auditoria não registra exclusão nenhuma (nem a
     * das entradas anteriores a ela) e a tela mostra o erro.
     *
     * @return void
     */
    public function testDeleteQueFalhaNoMeioNaoApagaNemAudita(): void
    {
        $this->loginAsUser();
        $idCategoria = $this->criaCategoriaComEntradas(3);
        $entradas = $this->getTableLocator()->get('Entradas');
        $tentativas = 0;
        $entradas->getEventManager()->on('Model.beforeDelete', function (EventInterface $evento) use (&$tentativas): void {
            if (++$tentativas === 2) {
                $evento->stopPropagation();
                $evento->setResult(false);
            }
        });

        $this->post('/categorias/delete', ['id' => $idCategoria]);

        $this->assertSame(2, $tentativas);
        $this->assertRedirect(['action' => 'index']);
        $this->assertFlashElement('flash/error');
        $this->assertTrue($this->getTableLocator()->get('Categorias')->exists(['id' => $idCategoria]));
        $this->assertSame(3, $entradas->find()->where(['categoria_id' => $idCategoria])->count());
        $this->assertSame(0, $this->getTableLocator()->get('Auditorias')->find()->where(['acao' => 'exclusao'])->count());
    }

    /**
     * Outra pessoa, ao mesmo tempo, move uma entrada para outra categoria e cria uma entrada nesta: a exclusão
     * espera as duas mudanças. A entrada movida sobrevive e a criada é excluída com registro na auditoria.
     *
     * @return void
     */
    public function testDeleteEsperaEntradaMovidaECriadaAoMesmoTempo(): void
    {
        $this->loginAsUser();
        $idCategoria = $this->criaCategoriaComEntradas(2);
        $entradas = $this->getTableLocator()->get('Entradas');
        $idMovida = (int)$entradas->find()->where(['categoria_id' => $idCategoria])->orderBy(['id'])->firstOrFail()->get('id');
        // Outro processo, com conexão própria: só confirma a transação depois que a exclusão já começou.
        $codigo = <<<'PHP'
            $banco = new PDO(getenv('KAW_DSN'), getenv('KAW_USUARIO'), getenv('KAW_SENHA'));
            $banco->beginTransaction();
            $banco->exec('UPDATE entradas SET categoria_id = 1 WHERE id = ' . (int)$argv[1]);
            echo $banco->query('INSERT INTO entradas (titulo, anotacoes, categoria_id, created, modified)
                VALUES (\'x\', \'x\', ' . (int)$argv[2] . ', now(), now()) RETURNING id')->fetchColumn(), "\n";
            usleep(500000);
            $banco->commit();
            PHP;
        $config = ConnectionManager::get('test')->config();
        $processo = proc_open(
            [PHP_BINARY, '-r', $codigo, '--', (string)$idMovida, (string)$idCategoria],
            [1 => ['pipe', 'w']],
            $saida,
            null,
            [
                'KAW_DSN' => sprintf(
                    'pgsql:host=%s;port=%s;dbname=%s',
                    $config['host'],
                    $config['port'] ?? 5432,
                    $config['database'],
                ),
                'KAW_USUARIO' => $config['username'],
                'KAW_SENHA' => $config['password'],
            ] + getenv(),
        );
        $this->assertIsResource($processo);
        $idCriada = (int)fgets($saida[1]);
        $this->assertGreaterThan(0, $idCriada);

        $this->post('/categorias/delete', ['id' => $idCategoria]);

        fclose($saida[1]);
        $this->assertSame(0, proc_close($processo));
        $this->assertFlashMessage('Excluído com sucesso');
        $this->assertTrue($entradas->exists(['id' => $idMovida, 'categoria_id' => 1]));
        $this->assertCount(0, $this->exclusoesAuditadas('entrada', [$idMovida]));
        $this->assertFalse($entradas->exists(['id' => $idCriada]));
        $this->assertCount(1, $this->exclusoesAuditadas('entrada', [$idCriada]));
    }

    /**
     * Durante a exclusão, nenhuma entrada sai da categoria nem entra nela: a outra conexão fica esperando.
     *
     * @return void
     */
    public function testDeleteTravaACategoriaEAsEntradas(): void
    {
        $this->loginAsUser();
        $idCategoria = $this->criaCategoriaComEntradas(2);
        $entradas = $this->getTableLocator()->get('Entradas');
        $idUltima = (int)$entradas->find()->where(['categoria_id' => $idCategoria])->orderByDesc('id')->firstOrFail()->get('id');
        $outra = new Connection(ConnectionManager::get('test')->config());
        $outra->execute("SET lock_timeout = '100ms'");
        $resultados = [];
        $tentar = function (string $sql) use ($outra): string {
            try {
                $outra->execute($sql);
            } catch (QueryException $e) {
                return (string)$e->getPrevious()?->getCode();
            }

            return 'passou';
        };
        $entradas->getEventManager()->on('Model.beforeDelete', function () use (&$resultados, $tentar, $idCategoria, $idUltima): void {
            $resultados = $resultados ?: [
                'mover' => $tentar('UPDATE entradas SET categoria_id = 1 WHERE id = ' . $idUltima),
                'criar' => $tentar('INSERT INTO entradas (titulo, anotacoes, categoria_id, created, modified)
                    VALUES (\'x\', \'x\', ' . $idCategoria . ', now(), now())'),
            ];
        });

        $this->post('/categorias/delete', ['id' => $idCategoria]);

        $outra->getDriver()->disconnect();
        $this->assertFlashMessage('Excluído com sucesso');
        // 55P03: lock_not_available, a trava não foi liberada no prazo.
        $this->assertSame(['mover' => '55P03', 'criar' => '55P03'], $resultados);
    }

    /**
     * A exclusão não decifra as entradas: uma ilegível não impede a exclusão da categoria e também é auditada.
     *
     * @return void
     */
    public function testDeleteComEntradaIlegivelExcluiEAudita(): void
    {
        $this->loginAsUser();
        $entradas = $this->getTableLocator()->get('Entradas');
        $ilegivel = str_repeat('x', 8);
        $entradas->updateAll(['titulo' => $ilegivel, 'password' => $ilegivel], ['id' => 1]);

        $this->post('/categorias/delete', ['id' => 1]);

        $this->assertFlashMessage('Excluído com sucesso');
        $this->assertFalse($entradas->exists(['id' => 1]));
        $this->assertCount(1, $this->exclusoesAuditadas('entrada', [1]));
    }

    /**
     * Outra pessoa está excluindo a categoria quando a edição é salva: a tela diz que nada foi salvo, a auditoria
     * não registra edição e a volta é para a lista de categorias.
     *
     * @return void
     */
    public function testEditDeCategoriaSendoExcluidaNaoDizQueSalvou(): void
    {
        $this->loginAsUser();
        $terminar = $this->outraPessoaExclui('categorias', 1);

        $this->post('/categorias/edit/1', ['nome' => 'Nome novo']);

        $terminar();
        $this->assertFlashMessage('Esta categoria foi excluída por outra pessoa. Nada foi salvo.');
        $this->assertFlashElement('flash/error');
        $this->assertRedirect(['action' => 'index']);
        $this->assertSame(0, $this->getTableLocator()->get('Categorias')->find()->count());
        $this->assertSame(0, $this->getTableLocator()->get('Auditorias')->find()->count());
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
     * @param string $contexto 'entrada' ou 'categoria'.
     * @param array<int> $ids Os registros excluídos.
     * @return array<\App\Model\Entity\Auditoria>
     */
    private function exclusoesAuditadas(string $contexto, array $ids): array
    {
        $registros = [];
        $consulta = $this->getTableLocator()->get('Auditorias')->find()
            ->where(['contexto' => $contexto, 'acao' => 'exclusao', 'id_entidade IN' => $ids])
            ->orderBy(['id_entidade']);
        foreach ($consulta as $registro) {
            $this->assertInstanceOf(Auditoria::class, $registro);
            $registros[] = $registro;
        }

        return $registros;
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
