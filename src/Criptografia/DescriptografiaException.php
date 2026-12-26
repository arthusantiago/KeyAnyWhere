<?php
declare(strict_types=1);

namespace App\Criptografia;

use RuntimeException;

/**
 * O dado guardado não pôde ser descriptografado (corrompido, cifrado com outra chave ou chave ausente).
 */
class DescriptografiaException extends RuntimeException
{
}
