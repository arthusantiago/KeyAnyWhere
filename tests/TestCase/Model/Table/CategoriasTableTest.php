<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\Auditoria;
use App\Model\Entity\Categoria;
use App\Model\Table\CategoriasTable;
use Authentication\Identity;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;

/**
 * App\Model\Table\CategoriasTable Test Case
 */
class CategoriasTableTest extends TestCase
{
    /**
     * Test subject
     *
     * @var \App\Model\Table\CategoriasTable
     */
    protected $Categorias;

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
     * setUp method
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $config = $this->getTableLocator()->exists('Categorias') ? [] : ['className' => CategoriasTable::class];
        $this->Categorias = $this->getTableLocator()->get('Categorias', $config);
    }

    /**
     * tearDown method
     *
     * @return void
     */
    public function tearDown(): void
    {
        unset($this->Categorias);

        parent::tearDown();
    }

    /**
     * Test validationDefault method - valid nome should pass
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefaultWithValidNome(): void
    {
        $categoria = $this->Categorias->newEntity([
            'nome' => 'Categoria Válida',
        ]);

        $result = $this->Categorias->save($categoria);
        $this->assertNotFalse($result, 'Failed to save categoria: ' . json_encode($categoria->getErrors()));
    }

    /**
     * Test validationDefault method - empty nome should fail
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefaultWithEmptyNomeFails(): void
    {
        $categoria = $this->Categorias->newEntity([
            'nome' => '',
        ]);

        $this->assertFalse($this->Categorias->save($categoria));
        $this->assertArrayHasKey('nome', $categoria->getErrors());
    }

    /**
     * Test validationDefault method - null nome should fail
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefaultWithNullNomeFails(): void
    {
        $categoria = $this->Categorias->newEntity([
            'nome' => null,
        ]);

        $this->assertFalse($this->Categorias->save($categoria));
        $this->assertArrayHasKey('nome', $categoria->getErrors());
    }

    /**
     * Test validationDefault method - nome exceeding 88 characters should fail
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefaultWithLongNomeFails(): void
    {
        $longNome = str_repeat('a', 89); // Max is 88

        $categoria = $this->Categorias->newEntity([
            'nome' => $longNome,
        ]);

        $this->assertFalse($this->Categorias->save($categoria));
        $this->assertArrayHasKey('nome', $categoria->getErrors());
    }

    /**
     * Test validationDefault method - nome with exactly 88 characters should pass
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefaultWithExactlyMaxLengthNome(): void
    {
        $nomeExact = str_repeat('a', 88); // Exactly max

        $categoria = $this->Categorias->newEntity([
            'nome' => $nomeExact,
        ]);

        $result = $this->Categorias->save($categoria);
        $this->assertNotFalse($result, 'Failed to save categoria: ' . json_encode($categoria->getErrors()));
    }

    /**
     * Test validationDefault method - XSS payload should fail
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefaultWithXSSPayloadFails(): void
    {
        $categoria = $this->Categorias->newEntity([
            'nome' => '<script>alert("XSS")</script>',
        ]);

        $this->assertFalse($this->Categorias->save($categoria));
        $this->assertArrayHasKey('nome', $categoria->getErrors());
    }

    /**
     * Test validationDefault method - XSS event handler payload should fail
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefaultWithEventHandlerXSSPayloadFails(): void
    {
        $categoria = $this->Categorias->newEntity([
            'nome' => '<img src=x onerror="alert(1)">',
        ]);

        $this->assertFalse($this->Categorias->save($categoria));
        $this->assertArrayHasKey('nome', $categoria->getErrors());
    }

    /**
     * Test validationDefault method - legitimate HTML entities should pass
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefaultWithHTMLEntities(): void
    {
        $categoria = $this->Categorias->newEntity([
            'nome' => 'Categoria & Empresa "Test"',
        ]);

        $result = $this->Categorias->save($categoria);
        $this->assertNotFalse($result, 'Failed to save categoria: ' . json_encode($categoria->getErrors()));
    }

    /**
     * Test validationDefault method - numeric nome should pass
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefaultWithNumericNome(): void
    {
        $categoria = $this->Categorias->newEntity([
            'nome' => '123456',
        ]);

        $result = $this->Categorias->save($categoria);
        $this->assertNotFalse($result, 'Failed to save categoria: ' . json_encode($categoria->getErrors()));
    }

    /**
     * Test validationDefault method - special characters should pass
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefaultWithSpecialCharacters(): void
    {
        $categoria = $this->Categorias->newEntity([
            'nome' => 'Banco@2024 #Principal!',
        ]);

        $result = $this->Categorias->save($categoria);
        $this->assertNotFalse($result, 'Failed to save categoria: ' . json_encode($categoria->getErrors()));
    }

    /**
     * Test reordenar() - reorders categorias alphabetically by decrypted nome
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::reordenar()
     */
    public function testReordenarOrdenaAlfabeticamentePeloNomeDescriptografado(): void
    {
        $zebra = $this->Categorias->newEntity(['nome' => 'Zebra']);
        $this->Categorias->save($zebra);
        $abelha = $this->Categorias->newEntity(['nome' => 'Abelha']);
        $this->Categorias->save($abelha);

        $this->Categorias->reordenar();

        $zebraRecarregada = $this->Categorias->get($zebra->id);
        $abelhaRecarregada = $this->Categorias->get($abelha->id);

        $this->assertLessThan($zebraRecarregada->posicao, $abelhaRecarregada->posicao);
    }

    /**
     * A reordenação é interna: grava as posições sem passar pelas regras, que travariam cada categoria.
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::reordenar()
     */
    public function testReordenarNaoPassaPelasRegras(): void
    {
        $this->Categorias->updateAll(['posicao' => 9], ['id' => 1]);
        $regras = 0;
        $this->Categorias->getEventManager()->on('Model.beforeRules', function () use (&$regras): void {
            $regras++;
        });

        $this->Categorias->reordenar();

        $this->assertSame(0, $regras);
        $this->assertSame(0, $this->Categorias->get(1)->posicao);
    }

    /**
     * Outra pessoa exclui uma categoria depois que a lista foi lida: ela é pulada, e as outras ganham a posição.
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::reordenar()
     */
    public function testReordenarPulaCategoriaExcluidaDuranteAReordenacao(): void
    {
        $abelha = $this->Categorias->saveOrFail($this->Categorias->newEntity(['nome' => 'Abelha']));
        $zebra = $this->Categorias->saveOrFail($this->Categorias->newEntity(['nome' => 'Zebra']));
        $this->Categorias->updateAll(['posicao' => 9], []);
        $consultas = 0;
        $this->Categorias->getEventManager()->on(
            'Model.beforeFind',
            function () use (&$consultas, $abelha): void {
                // A primeira consulta lê a lista; a exclusão acontece logo depois dela.
                if (++$consultas === 2) {
                    $this->Categorias->getConnection()->delete('categorias', ['id' => $abelha->id]);
                }
            },
        );

        $this->Categorias->reordenar();

        $this->assertFalse($this->Categorias->exists(['id' => $abelha->id]));
        $this->assertSame(1, $this->Categorias->get(1)->posicao);
        $this->assertSame(2, $this->Categorias->get($zebra->id)->posicao);
    }

    /**
     * Test validationDefault method
     *
     * @return void
     * @uses \App\Model\Table\CategoriasTable::validationDefault()
     */
    public function testValidationDefault(): void
    {
        // This is the legacy test - all real tests are above
        $this->testValidationDefaultWithValidNome();
    }

    /**
     * Salvar uma categoria com identidade autenticada deve criar um registro de auditoria
     * listando o campo alterado, sem persistir os valores de 'antes'/'depois'.
     *
     * @return void
     */
    public function testSalvarCategoriaComIdentidadeCriaRegistroDeAuditoria(): void
    {
        $request = (new ServerRequest())->withAttribute('identity', new Identity(['id' => 1]));
        Router::setRequest($request);

        $categoria = $this->Categorias->newEntity(['nome' => 'Categoria Auditada']);
        $resultado = $this->Categorias->save($categoria);
        $this->assertNotFalse($resultado, 'Failed to save categoria: ' . json_encode($categoria->getErrors()));

        $auditorias = $this->getTableLocator()->get('Auditorias');
        $registro = $auditorias->find()
            ->where(['contexto' => 'categoria', 'id_entidade' => $categoria->id])
            ->first();

        $this->assertInstanceOf(Auditoria::class, $registro, 'Nenhum registro de auditoria foi criado.');
        $this->assertSame('criacao', $registro->acao);
        $this->assertSame(1, $registro->usuario_id);
        $alteracoes = $registro->alteracoes;
        $this->assertIsArray($alteracoes);
        $this->assertArrayHasKey('nome', $alteracoes);
        $this->assertSame('', $alteracoes['nome']['antes']);
        $this->assertSame('', $alteracoes['nome']['depois']);
    }

    /**
     * Salvar uma categoria sem identidade não deve quebrar o save de negócio, e a ação
     * deve ser auditada com usuario_id nulo (coluna nullable desde 2026-10-12).
     *
     * @return void
     */
    public function testSalvarCategoriaSemIdentidadeAuditaComUsuarioNulo(): void
    {
        $categoria = $this->Categorias->newEntity(['nome' => 'Categoria Sem Identidade']);
        $resultado = $this->Categorias->save($categoria);
        $this->assertNotFalse($resultado, 'Failed to save categoria: ' . json_encode($categoria->getErrors()));

        $auditorias = $this->getTableLocator()->get('Auditorias');
        $registro = $auditorias->find()
            ->where(['contexto' => 'categoria', 'id_entidade' => $categoria->id])
            ->first();

        // Sem identidade (ex.: primeiro usuário em configInicial), a ação também é auditada.
        $this->assertInstanceOf(Auditoria::class, $registro, 'A ação sem usuário autenticado também deve ser auditada.');
        $this->assertSame('criacao', $registro->get('acao'));
        $this->assertNull($registro->get('usuario_id'));
        $this->assertSame(['antes' => '', 'depois' => ''], $registro->get('alteracoes')['nome']);
    }

    /**
     * Atualizar uma categoria existente deve persistir a alteração no banco e,
     * com identidade autenticada, criar um registro de auditoria de 'edicao'
     * listando 'nome' como alterado, sem persistir os valores de 'antes'/'depois'.
     *
     * @return void
     */
    public function testAtualizarCategoriaComIdentidadeCriaRegistroDeAuditoriaDeEdicao(): void
    {
        $request = (new ServerRequest())->withAttribute('identity', new Identity(['id' => 1]));
        Router::setRequest($request);

        $categoria = $this->Categorias->get(1);
        $categoria = $this->Categorias->patchEntity($categoria, ['nome' => 'Categoria Atualizada']);
        $resultado = $this->Categorias->save($categoria);
        $this->assertNotFalse($resultado, 'Failed to update categoria: ' . json_encode($categoria->getErrors()));

        $categoriaRecarregada = $this->Categorias->get(1);
        $this->assertSame('Categoria Atualizada', $categoriaRecarregada->nomeDescrip());

        $auditorias = $this->getTableLocator()->get('Auditorias');
        $registro = $auditorias->find()
            ->where(['contexto' => 'categoria', 'id_entidade' => 1, 'acao' => 'edicao'])
            ->first();

        $this->assertInstanceOf(Auditoria::class, $registro, 'Nenhum registro de auditoria de edição foi criado.');
        $alteracoes = $registro->alteracoes;
        $this->assertIsArray($alteracoes);
        $this->assertArrayHasKey('nome', $alteracoes);
        $this->assertSame('', $alteracoes['nome']['antes']);
        $this->assertSame('', $alteracoes['nome']['depois']);
    }

    /**
     * Excluir uma categoria sem entradas dependentes deve removê-la do banco e,
     * com identidade autenticada, criar um registro de auditoria de 'exclusao'.
     *
     * @return void
     */
    public function testExcluirCategoriaComIdentidadeCriaRegistroDeAuditoriaDeExclusao(): void
    {
        $request = (new ServerRequest())->withAttribute('identity', new Identity(['id' => 1]));
        Router::setRequest($request);

        $categoria = $this->Categorias->newEntity(['nome' => 'Categoria Descartável']);
        $this->Categorias->save($categoria);
        $id = $categoria->id;

        $resultado = $this->Categorias->delete($categoria);
        $this->assertTrue($resultado, 'Failed to delete categoria.');
        $this->assertFalse($this->Categorias->exists(['id' => $id]));

        $auditorias = $this->getTableLocator()->get('Auditorias');
        $registro = $auditorias->find()
            ->where(['contexto' => 'categoria', 'id_entidade' => $id, 'acao' => 'exclusao'])
            ->first();

        $this->assertInstanceOf(Auditoria::class, $registro, 'Nenhum registro de auditoria de exclusão foi criado.');
    }

    /**
     * A listagem recebe a quantidade de entradas de cada categoria, com os campos de sempre e sem as entradas.
     *
     * @return void
     */
    public function testFindComQuantidadeEntradas(): void
    {
        $vazia = $this->Categorias->saveOrFail($this->Categorias->newEntity(['nome' => 'Categoria Vazia']));

        $query = $this->Categorias->find('comQuantidadeEntradas')->orderBy(['Categorias.id']);
        [$comUma, $semNenhuma] = $query->all()->toList();

        $this->assertSame(2, $query->count());
        $this->assertInstanceOf(Categoria::class, $comUma);
        $this->assertSame(1, $comUma->quantidade_entradas);
        $this->assertSame('Categoria de Teste', $comUma->nomeExibicao());
        $this->assertFalse($comUma->has('entradas'));
        $this->assertSame($vazia->get('id'), $semNenhuma->get('id'));
        $this->assertSame(0, $semNenhuma->get('quantidade_entradas'));
    }
}
