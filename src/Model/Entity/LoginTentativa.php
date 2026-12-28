<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Uma tentativa de login que ainda conta para o bloqueio por conta ou por IP.
 *
 * @property int $id
 * @property string $chave HMAC do IP, do e-mail digitado ou do id do usuário.
 * @property int $expires Segundos (época Unix).
 */
class LoginTentativa extends Entity
{
    /**
     * Gravada só pela LoginTentativasTable, nunca com dados de um formulário.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [];
}
