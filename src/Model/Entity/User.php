<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Application;
use App\Criptografia\Criptografia;
use App\Criptografia\DescriptografiaException;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Log\Log;
use Cake\ORM\Entity;
use PragmaRX\Google2FA\Google2FA;
use function Cake\Core\env;

/**
 * User Entity
 *
 * @property int $id
 * @property string $username
 * @property string $email
 * @property string $password
 * @property string|null $tfa_secret
 * @property bool $tfa_ativo
 * @property int|null $tfa_ultimo_passo Intervalo de 30 segundos do último código do 2FA aceito.
 * @property bool $root Se o usuário e administrador
 * @property int $LENGTH_SECRET_2FA
 * @property \Cake\I18n\DateTime $created
 * @property \Cake\I18n\DateTime $modified
 *
 * @property \App\Model\Entity\Entrada[] $entradas
 * @property \App\Model\Entity\Session[] $sessions
 */
class User extends Entity
{
    public const LENGTH_SECRET_2FA = 32;

    /**
     * Variável de ambiente que, só em desenvolvimento, desliga a verificação do código do 2FA no login
     * (ver ignoraVerificacao2fa()). Fica fora do config/.env.example de propósito.
     */
    public const VARIAVEL_IGNORA_2FA = 'DESENVOLVIMENTO_IGNORA_2FA';

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array
     */
    protected array $_accessible = [
        'username' => true,
        'email' => true,
        'password' => true,
        'created' => true,
        'modified' => true,
        'entradas' => true,
        'tfa_secret' => false,
        'tfa_ativo' => false,
        'tfa_ultimo_passo' => false,
        'root' => false,
    ];

    /**
     * Fields that are excluded from JSON versions of the entity.
     *
     * @var array
     */
    protected array $_hidden = [
        'password',
        'tfa_secret',
        'tfa_ativo',
        'tfa_ultimo_passo',
        'root',
    ];

    /**
     * Retorna o username encurtado até o tamanho informado.
     *
     * @param int $tamanho
     * @return string
     */
    public function usernameEncurtado(int $tamanho = 15): string
    {
        $complemento = strlen($this->username) > $tamanho ? '(...)' : '';

        return substr($this->username, 0, $tamanho) . $complemento;
    }

    /**
     * Documentação do CakePHP sobre accessors-mutators:
     * https://book.cakephp.org/4/en/orm/entities.html#accessors-mutators
     *
     * @param string $password
     * @see \App\Model\Entity\User::$password
     */
    protected function _setPassword(string $password): string
    {
        return (new DefaultPasswordHasher())->hash($password);
    }

    /**
     * Mutator usado para criptografar o segredo do 2FA.
     *
     * @param string $secret
     * @see \App\Model\Entity\User::$tfa_secret
     */
    protected function _setTfaSecret(string $secret): string
    {
        return Criptografia::criptografar($secret);
    }

    /**
     * Os campos guardados criptografados (lidos pela troca da chave).
     *
     * @return array<string>
     */
    public static function camposCriptografados(): array
    {
        return ['tfa_secret'];
    }

    /**
     * Retorna o segredo do 2FA descriptografado.
     *
     * @return string
     */
    public function descripSecret2FA(): string
    {
        return Criptografia::descriptografar($this->tfa_secret);
    }

    /**
     * Gera um novo segredo para o 2FA.
     *
     * @return string
     */
    public function geraSecret2FA(): string
    {
        return (new Google2FA())->generateSecretKey(User::LENGTH_SECRET_2FA);
    }

    /**
     * Se a verificação do código do 2FA está desligada no login.
     *
     * Só com as duas condições: ambiente de desenvolvimento e a variável de ambiente VARIAVEL_IGNORA_2FA
     * ligada por quem desenvolve. O ambiente sozinho não basta: ele é detectado por `debug` e pelo
     * config/.env, que uma instalação de produção copiada dos exemplos também pode ter, e aí qualquer
     * código passaria.
     *
     * @return bool
     */
    public static function ignoraVerificacao2fa(): bool
    {
        return Application::isTheExecutionEnvironment(Application::DESENVOLVIMENTO)
            && filter_var(env(self::VARIAVEL_IGNORA_2FA), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * O passo (intervalo de 30 segundos) do código do 2FA, se ele é válido e mais novo que o último aceito.
     * Quem aceita o código precisa gastá-lo (UsersTable::gastarCodigo2fa()).
     *
     * Com o segredo ilegível, nenhum código é aceito: o administrador gera um QR Code novo.
     *
     * @param string $codigo
     * @return int|null Nulo se o código não vale.
     */
    public function passoDoCodigo2fa(string $codigo): ?int
    {
        try {
            $segredo = $this->descripSecret2FA();
        } catch (DescriptografiaException $ex) {
            Log::error('Segredo do 2FA ilegível', ['id_entidade' => $this->id, 'motivo' => $ex->getMessage()]);

            return null;
        }

        $passo = (new Google2FA())->verifyKeyNewer($segredo, $codigo, $this->tfa_ultimo_passo ?? 0);

        return is_int($passo) ? $passo : null;
    }

    /**
     * Mutator usado para normalizar o email em caixa baixa.
     *
     * @param string $email
     * @see \App\Model\Entity\User::$email
     */
    protected function _setEmail(string $email): string
    {
        return strtolower($email);
    }
}
