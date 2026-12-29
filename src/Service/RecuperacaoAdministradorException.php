<?php
declare(strict_types=1);

namespace App\Service;

use RuntimeException;

/**
 * O RecuperacaoAdministrador recusou o que foi pedido. A mensagem é para quem opera o servidor.
 */
class RecuperacaoAdministradorException extends RuntimeException
{
}
