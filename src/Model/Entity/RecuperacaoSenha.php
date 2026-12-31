<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Um link de recuperação de senha em aberto. O token em si nunca é guardado, só o hash dele.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property int $expires Segundos (época Unix).
 */
class RecuperacaoSenha extends Entity
{
    /**
     * Gravado só pela RecuperacoesSenhaTable, nunca com dados de um formulário.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [];

    /**
     * @var list<string>
     */
    protected array $_hidden = ['token_hash'];
}
