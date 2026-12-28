<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Um pedido de recuperação de senha que ainda conta para o limite por conta ou por IP.
 *
 * @property int $id
 * @property string $chave HMAC do IP ou do e-mail digitado.
 * @property int $expires Segundos (época Unix).
 */
class RecuperacaoSenhaPedido extends Entity
{
    /**
     * Gravado só pela RecuperacoesSenhaPedidosTable, nunca com dados de um formulário.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [];
}
