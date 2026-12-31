<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Custom\ValidatorKaw;
use App\Model\Entity\RecuperacaoSenha;
use App\Model\Entity\User;
use Cake\I18n\DateTime;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Links de recuperação de senha em aberto: criar, validar, consumir e cancelar.
 *
 * O banco só tem o SHA-256 do token (64 caracteres hexadecimais, 256 bits aleatórios): quem lê a tabela
 * não consegue montar o link. Um registro existe só enquanto o link pode ser usado; usar, cancelar ou
 * vencer é apagar.
 *
 * Um link novo não cancela o anterior, senão um terceiro que soubesse o e-mail da pessoa invalidaria o
 * link dela com pedidos repetidos. Trocar a senha ou o e-mail, por qualquer caminho, cancela todos
 * (UsersTable::afterSave()).
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\UsersTable> $Users
 * @method \App\Model\Entity\RecuperacaoSenha newEmptyEntity()
 * @method \App\Model\Entity\RecuperacaoSenha saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @extends \Cake\ORM\Table<array{}>
 */
class RecuperacoesSenhaTable extends Table
{
    public const VALIDADE_SEGUNDOS = 3600;

    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('recuperacoes_senha');
        $this->setEntityClass(RecuperacaoSenha::class);
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('Users', ['foreignKey' => 'user_id', 'joinType' => 'INNER']);

        $this->_validatorClass = ValidatorKaw::class;
    }

    /**
     * @param \App\Model\Custom\ValidatorKaw $validator Validator instance.
     * @return \App\Model\Custom\ValidatorKaw
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('user_id', ValidatorKaw::mensagemErroPadrao('integer', ['Usuário']))
            ->requirePresence('user_id', 'create', ValidatorKaw::mensagemErroPadrao('requirePresence', ['Usuário']));

        return $validator;
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            $rules->existsIn(
                ['user_id'],
                'Users',
                ValidatorKaw::mensagemErroPadrao('existsIn', ['user_id', 'Users']),
            ),
            ['errorField' => 'user_id'],
        );

        return $rules;
    }

    /**
     * Cria um link para o usuário e devolve o token (64 caracteres hexadecimais), que só existe aqui e no
     * e-mail. Apaga os vencidos de todos os usuários.
     *
     * Nulo quando o usuário não existe mais ou mudou de e-mail depois de lido: o link iria para um
     * endereço que já não é o da conta.
     *
     * @param \App\Model\Entity\User $user
     * @return string|null
     */
    public function criarToken(User $user): ?string
    {
        return $this->getConnection()->transactional(function () use ($user): ?string {
            $atual = $this->Users->find()
                ->select(['id', 'email'])
                ->where(['id' => $user->id])
                ->epilog('FOR UPDATE')
                ->first();
            if (!$atual instanceof User || $atual->email !== $user->email) {
                return null;
            }

            $agora = DateTime::now()->getTimestamp();
            $this->deleteAll(['expires <=' => $agora]);

            $token = bin2hex(random_bytes(32));
            $recuperacao = $this->newEmptyEntity();
            $recuperacao->user_id = $user->id;
            $recuperacao->token_hash = self::hash($token);
            $recuperacao->expires = $agora + self::VALIDADE_SEGUNDOS;
            $this->saveOrFail($recuperacao);

            return $token;
        });
    }

    /**
     * O link do token, se ele tem o formato certo, existe e não venceu. Não o consome.
     *
     * @param string $token O token recebido no endereço.
     * @return \App\Model\Entity\RecuperacaoSenha|null
     */
    public function validarToken(string $token): ?RecuperacaoSenha
    {
        if (preg_match('/^[0-9a-f]{64}$/D', $token) !== 1) {
            return null;
        }

        return $this->validarHash(self::hash($token));
    }

    /**
     * Como validarToken(), pelo hash (o que fica na sessão depois do primeiro acesso).
     *
     * @param string $hash
     * @return \App\Model\Entity\RecuperacaoSenha|null
     */
    public function validarHash(string $hash): ?RecuperacaoSenha
    {
        $recuperacao = $this->find()->where($this->condicaoEmAberto($hash))->first();

        return $recuperacao instanceof RecuperacaoSenha ? $recuperacao : null;
    }

    /**
     * Consome o link. Numa disputa, só uma requisição recebe `true`. Chame na mesma transação que grava a
     * senha nova: se ela não for gravada, o link continua valendo.
     *
     * @param string $hash
     * @return bool
     */
    public function consumir(string $hash): bool
    {
        return $this->deleteAll($this->condicaoEmAberto($hash)) === 1;
    }

    /**
     * Cancela todos os links em aberto do usuário.
     *
     * @param int $idUser
     * @return void
     */
    public function cancelarDoUsuario(int $idUser): void
    {
        $this->deleteAll(['user_id' => $idUser]);
    }

    /**
     * @param string $token
     * @return string
     */
    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @param string $hash
     * @return array<string, mixed>
     */
    private function condicaoEmAberto(string $hash): array
    {
        return ['token_hash' => $hash, 'expires >' => DateTime::now()->getTimestamp()];
    }
}
