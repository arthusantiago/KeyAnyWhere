<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Log\Seguranca;
use Cake\ORM\Entity;
use function Cake\I18n\__;

/**
 * Um evento de segurança mostrado ao usuário (tabela `eventos_seguranca`). Gravado só pelo
 * App\Log\Engine\EventosSegurancaLog, nunca editado pela aplicação.
 *
 * @property int $id
 * @property string $evento Uma das constantes de App\Log\Seguranca.
 * @property string $nivel Nível PSR-3 (`notice`, `warning`, `alert`).
 * @property int|null $usuario_id A conta afetada.
 * @property string|null $ip
 * @property \Cake\I18n\DateTime $created
 * @property \App\Model\Entity\User|null $user
 */
class EventoSeguranca extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'evento' => true,
        'nivel' => true,
        'usuario_id' => true,
        'ip' => true,
        'created' => true,
    ];

    /**
     * Descrição do evento para a tela.
     *
     * @return string
     */
    public function titulo(): string
    {
        return match ($this->evento) {
            Seguranca::LOGIN_CREDENCIAL_INVALIDA => __('Login com senha incorreta'),
            Seguranca::LOGIN_2FA_INVALIDO => __('Login com código do segundo fator incorreto'),
            Seguranca::LOGIN_BLOQUEADO => __('Login bloqueado por excesso de tentativas'),
            Seguranca::LOGIN_2FA_BLOQUEADO => __('Segundo fator bloqueado por excesso de códigos errados'),
            Seguranca::ACESSO_SOMENTE_ROOT => __('Tentativa de acessar uma tela de administrador'),
            Seguranca::XSS_DETECTADO => __('Conteúdo malicioso bloqueado'),
            Seguranca::RECUPERACAO_SENHA_PEDIDA => __('Pedido de recuperação de senha'),
            Seguranca::RECUPERACAO_SENHA_LIMITE => __('Excesso de pedidos de recuperação de senha'),
            Seguranca::SENHA_REDEFINIDA => __('Senha alterada pela recuperação de senha'),
            Seguranca::RECUPERACAO_ADMINISTRADOR_LINK => __('Link para recuperar o acesso de um administrador'),
            Seguranca::ADMINISTRADOR_RECUPERADO => __('Acesso de administrador recuperado com um segundo fator novo'),
            default => $this->evento,
        };
    }

    /**
     * Classe do Bootstrap para o nível (badge na tela).
     *
     * @return string
     */
    public function classeNivel(): string
    {
        return match ($this->nivel) {
            'alert', 'critical', 'emergency' => 'text-bg-danger',
            'warning', 'error' => 'text-bg-warning',
            default => 'text-bg-secondary',
        };
    }

    /**
     * O usuário afetado, para a tela: o nome, "Usuário excluído (#id)" ou um traço quando não há conta
     * (ex.: login com um e-mail que não existe).
     *
     * @return string
     */
    public function descricaoUsuario(): string
    {
        if ($this->user !== null) {
            return $this->user->username;
        }

        if ($this->usuario_id === null) {
            return '—';
        }

        return __('Usuário excluído (#{0})', $this->usuario_id);
    }
}
