<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Auditoria\AuditavelTrait;
use App\Model\Custom\ValidatorKaw;
use App\Model\Entity\Categoria;
use ArrayObject;
use Cake\Database\Expression\QueryExpression;
use Cake\Event\EventInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use function Cake\I18n\__;

/**
 * Categorias Model
 *
 * @property \App\Model\Table\EntradasTable&\Cake\ORM\Association\HasMany $Entradas
 * @method \App\Model\Entity\Categoria newEmptyEntity()
 * @method \App\Model\Entity\Categoria newEntity(array $data, array $options = [])
 * @method \App\Model\Entity\Categoria[] newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Categoria get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Categoria findOrCreate(\Cake\ORM\Query\SelectQuery|callable|array $search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\Categoria patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \App\Model\Entity\Categoria[] patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Categoria|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Categoria saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Categoria[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Categoria>|false saveMany(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Categoria[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Categoria> saveManyOrFail(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Categoria[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Categoria>|false deleteMany(iterable $entities, array $options = [])
 * @method \App\Model\Entity\Categoria[]|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Categoria> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}>
 */
class CategoriasTable extends Table
{
    use AuditavelTrait;
    use RegistroExcluidoTrait;

    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('categorias');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        // Mascara antes/depois: este app guarda segredos (credenciais) e a trilha de
        // auditoria é imutável — guarda só o nome dos campos alterados.
        $this->adicionarAuditoria('categoria', mascararAlteracoes: true);

        // As entradas são excluídas uma a uma pelo ORM, antes da categoria e na mesma transação: apagadas só pela
        // chave estrangeira do banco (ON DELETE CASCADE), elas sumiriam sem registro na auditoria.
        $this->hasMany('Entradas', [
            'foreignKey' => 'categoria_id',
            'dependent' => true,
            'cascadeCallbacks' => true,
        ]);

        $this->_validatorClass = ValidatorKaw::class;
    }

    /**
     * Default validation rules.
     *
     * @param \App\Model\Custom\ValidatorKaw $validator Validator instance.
     * @return \App\Model\Custom\ValidatorKaw
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->scalar('nome')
            ->maxLength('nome', 88, ValidatorKaw::mensagemErroPadrao('maxLength', ['Nome', 88]))
            ->requirePresence('nome', 'create', ValidatorKaw::mensagemErroPadrao('requirePresence', ['Nome']))
            ->notEmptyString('nome', ValidatorKaw::mensagemErroPadrao('notEmptyString', ['Nome']))
            ->checkXSS('nome', ValidatorKaw::mensagemErroPadrao('checkXSS', ['Nome']));

        return $validator;
    }

    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        return $this->recusarRegistroExcluido(
            $rules,
            __('Esta categoria foi excluída por outra pessoa. Nada foi salvo.'),
        );
    }

    /**
     * Trava a categoria e depois as entradas dela, até o fim da transação da exclusão, antes de a associação ler
     * quais entradas excluir. Com a categoria travada, nenhuma entrada é criada nela nem movida para ela; com as
     * entradas travadas, nenhuma é movida para outra. Sem isso, a exclusão levaria uma entrada que acabou de ir
     * para outra categoria, e uma recém-criada sumiria sem registro na auditoria.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     * @param \App\Model\Entity\Categoria $categoria
     * @param \ArrayObject<string, mixed> $options
     * @return void
     */
    public function beforeDelete(EventInterface $event, Categoria $categoria, ArrayObject $options): void
    {
        $this->find()->select(['id'])->where(['id' => $categoria->id])->epilog('FOR UPDATE')->toArray();
        $this->Entradas->find()
            ->select(['id'])
            ->where(['categoria_id' => $categoria->id])
            ->orderBy(['id'])
            ->epilog('FOR UPDATE')
            ->toArray();
    }

    /**
     * Traz com cada categoria a quantidade de entradas dela (`quantidade_entradas`), contada pelo banco na mesma
     * consulta: nenhuma entrada é lida.
     *
     * @param \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Categoria> $query
     * @return \Cake\ORM\Query\SelectQuery<\App\Model\Entity\Categoria>
     */
    public function findComQuantidadeEntradas(SelectQuery $query): SelectQuery
    {
        $quantidade = $this->Entradas->find();
        $quantidade
            ->select([$quantidade->func()->count('*')])
            ->where(fn(QueryExpression $exp) => $exp->equalFields('Entradas.categoria_id', 'Categorias.id'));

        return $query
            ->select(['quantidade_entradas' => $quantidade])
            ->enableAutoFields();
    }

    /**
     * Reordena as categorias no BD.
     * Por padrão as categorias são ordenadas alfabeticamente.
     *
     * @access public
     * @return void
     */
    public function reordenar(): void
    {
        $categorias = $this
            ->find('all')
            ->select(['id', 'nome'])
            ->toArray();
        $novaOrdenacao = [];

        /** @var \App\Model\Entity\Categoria $categoria */
        foreach ($categorias as $categoria) {
            $novaOrdenacao[] = $categoria->nomeExibicao() . '-' . $categoria->id;
            unset($categoria);
        }
        unset($categorias);
        sort($novaOrdenacao, SORT_STRING | SORT_FLAG_CASE);

        foreach ($novaOrdenacao as $novaPosicao => $nomeCate) {
            $posicao = strripos($nomeCate, '-');
            $idCategoria = substr($nomeCate, ++$posicao);
            /** @var \App\Model\Entity\Categoria|null $categoria */
            $categoria = $this->find()->where(['id' => $idCategoria])->first();
            // Outra pessoa pode ter excluído a categoria depois da leitura da lista.
            if ($categoria === null) {
                continue;
            }
            $categoria->posicao = $novaPosicao;
            // Reordenação interna, não é ação do usuário: sem isso, cada criação/edição de
            // categoria geraria registros de 'edicao' a mais na auditoria. E sem as regras: uma
            // categoria que outra pessoa acabou de excluir não precisa de posição.
            $this->save($categoria, ['auditoria_acao' => false, 'checkRules' => false]);
            unset($nomeCate, $categoria);
        }
        unset($novaOrdenacao);
    }
}
