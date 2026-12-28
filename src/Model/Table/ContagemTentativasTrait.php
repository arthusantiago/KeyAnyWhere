<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\I18n\DateTime;
use Cake\Utility\Security;

/**
 * Contagem de tentativas por chave, numa tabela com `chave` e `expires` (segundos, época Unix): cada linha
 * é uma tentativa que ainda conta.
 *
 * @phpstan-require-extends \Cake\ORM\Table
 */
trait ContagemTentativasTrait
{
    /**
     * Conta uma tentativa em todas as chaves, se ela couber em todos os limites.
     *
     * A recusada não conta: senão o limite se prolongaria enquanto alguém insistisse.
     *
     * @param array<string, int> $limites Chave (ver chave()) => máximo na janela. Quem chama usa sempre a
     *   mesma ordem (IP antes da conta), para as travas de duas tentativas simultâneas não se cruzarem.
     * @param int $janela Em segundos.
     * @return bool
     */
    private function contar(array $limites, int $janela): bool
    {
        return $this->getConnection()->transactional(function () use ($limites, $janela): bool {
            $agora = DateTime::now()->getTimestamp();

            foreach ($limites as $chave => $limite) {
                // Sem a trava, tentativas simultâneas leriam a mesma contagem e passariam todas.
                $this->getConnection()->execute(
                    'SELECT pg_advisory_xact_lock(hashtextextended(:chave, 0))',
                    ['chave' => $chave],
                );
                $usadas = $this->find()->where(['chave' => $chave, 'expires >' => $agora])->count();
                if ($usadas >= $limite) {
                    return false;
                }
            }

            $this->deleteAll(['expires <=' => $agora]);
            foreach (array_keys($limites) as $chave) {
                $tentativa = $this->newEmptyEntity();
                $tentativa->set('chave', $chave);
                $tentativa->set('expires', $agora + $janela);
                $this->saveOrFail($tentativa);
            }

            return true;
        });
    }

    /**
     * HMAC, e não um hash simples: o valor original não se descobre por tentativa.
     *
     * @param string $tipo
     * @param string $valor
     * @return string
     */
    private function chave(string $tipo, string $valor): string
    {
        return hash_hmac('sha256', $tipo . ':' . $valor, Security::getSalt());
    }
}
