<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Log\Log;
use function Cake\I18n\__;

/**
 * O aviso e o log de um registro que não pode ser editado, porque um dado guardado está ilegível.
 *
 * @mixin \Cake\Controller\Controller
 */
trait DadoIlegivelTrait
{
    /**
     * @param string $entidade
     * @param int $id
     * @param array<string> $campos Só os nomes: o valor nunca vai para o log.
     * @return void
     */
    private function registraDadoIlegivel(string $entidade, int $id, array $campos): void
    {
        Log::error('Dado criptografado ilegível', [
            'entidade' => $entidade,
            'id_entidade' => $id,
            'campos' => $campos,
        ]);
    }

    /**
     * @param string $entidade
     * @param int $id
     * @param array<string> $campos
     * @return void
     */
    private function recusaEdicaoIlegivel(string $entidade, int $id, array $campos): void
    {
        $this->registraDadoIlegivel($entidade, $id, $campos);
        $this->Flash->error(__('Não foi possível ler os dados guardados, e por isso a edição não abriu. '
            . 'Nada foi alterado. Avise o administrador do sistema.'));
    }
}
