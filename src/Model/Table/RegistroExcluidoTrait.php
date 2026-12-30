<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;

/**
 * Recusa a edição de um registro que outra pessoa excluiu depois que ele foi lido.
 *
 * O UPDATE de uma linha que não existe mais não dá erro, e o CakePHP não confere quantas linhas mudaram: o `save()`
 * diria que salvou, e a auditoria registraria a edição.
 *
 * @mixin \Cake\ORM\Table
 */
trait RegistroExcluidoTrait
{
    /**
     * A regra trava a linha até o fim da transação, com a mesma trava do UPDATE: espera uma exclusão em andamento
     * terminar e, se o registro continua lá, ninguém o exclui antes da gravação.
     *
     * @param \Cake\ORM\RulesChecker $rules
     * @param string $mensagem
     * @return \Cake\ORM\RulesChecker
     */
    private function recusarRegistroExcluido(RulesChecker $rules, string $mensagem): RulesChecker
    {
        return $rules->addUpdate(
            fn(EntityInterface $registro): bool => $this->find()
                ->select(['id'])
                ->where(['id' => $registro->get('id')])
                ->epilog('FOR NO KEY UPDATE')
                ->toArray() !== [],
            'registroExcluido',
            ['errorField' => 'id', 'message' => $mensagem],
        );
    }

    /**
     * @param \Cake\Datasource\EntityInterface $registro O registro que o `save()` recusou.
     * @return string|null A mensagem, se a recusa foi porque o registro não existe mais.
     */
    public function mensagemRegistroExcluido(EntityInterface $registro): ?string
    {
        return $registro->getError('id')['registroExcluido'] ?? null;
    }
}
