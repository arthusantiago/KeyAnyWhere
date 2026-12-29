<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use RuntimeException;

/**
 * O link em aberto que devolve o acesso a um administrador. O token em si nunca é guardado, só o hash dele.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property int $expires Segundos (época Unix).
 * @property bool $permite_nova_senha Se o link permite criar outra senha; senão, ele pede a atual.
 * @property int|null $tfa_ultimo_passo O último código do 2FA aceito quando o link foi gerado.
 * @property \App\Model\Entity\User $user
 */
class LinkRecuperacaoAdministrador extends Entity
{
    /**
     * Gravado só pela LinksRecuperacaoAdministradorTable, nunca com dados de um formulário.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [];

    /**
     * @var list<string>
     */
    protected array $_hidden = ['token_hash'];

    /**
     * O último código do 2FA que o usuário gastou.
     *
     * Com o cache do esquema anterior à coluna `tfa_ultimo_passo`, ela não vem na busca, e um login ficaria
     * despercebido: aí é um erro, e nunca uma liberação.
     *
     * @param \App\Model\Entity\User $user
     * @return int|null
     * @throws \RuntimeException
     */
    public static function ultimoPassoDoUsuario(User $user): ?int
    {
        if (!$user->has('tfa_ultimo_passo')) {
            throw new RuntimeException(
                'Limpe o cache do esquema do banco (bin/cake schema_cache clear): falta users.tfa_ultimo_passo.',
            );
        }

        return $user->tfa_ultimo_passo;
    }

    /**
     * Se o administrador entrou com o 2FA depois de o link ser gerado: ele não perdeu o segundo fator, e o link
     * não vale mais.
     *
     * @param \App\Model\Entity\User $user
     * @return bool
     * @throws \RuntimeException Ver ultimoPassoDoUsuario().
     */
    public function anuladoPeloLogin(User $user): bool
    {
        return (int)self::ultimoPassoDoUsuario($user) > (int)$this->tfa_ultimo_passo;
    }
}
