<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\User;
use Cake\I18n\DateTime;
use Cake\Routing\Router;
use SensitiveParameter;

/**
 * Um link recém-gerado pelo RecuperacaoAdministrador. É o único lugar com o token: o banco só tem o hash.
 */
final readonly class LinkAdministradorGerado
{
    /**
     * @param \App\Model\Entity\User $administrador Já com o e-mail novo, se ele foi trocado.
     * @param string $token
     * @param \Cake\I18n\DateTime $expira
     */
    public function __construct(
        public User $administrador,
        #[SensitiveParameter]
        public string $token,
        public DateTime $expira,
    ) {
    }

    /**
     * @param string $urlBase Ver Configuracao\EnderecoBase.
     * @return string O endereço completo do link.
     */
    public function endereco(string $urlBase): string
    {
        return $urlBase . Router::url(RecuperacaoAdministradorLink::CAMINHO . '/' . $this->token);
    }
}
