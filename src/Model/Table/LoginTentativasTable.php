<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\LoginTentativa;
use Cake\ORM\Table;

/**
 * Tentativas recentes de login, para o bloqueio por conta e por IP: a senha e o código do segundo fator
 * têm contagens separadas.
 *
 * A tentativa conta antes de o resultado dela ser usado: com o limite atingido, nem a senha certa entra.
 *
 * @method \App\Model\Entity\LoginTentativa newEmptyEntity()
 * @method \App\Model\Entity\LoginTentativa saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @extends \Cake\ORM\Table<array{}>
 */
class LoginTentativasTable extends Table
{
    use ContagemTentativasTrait;

    public const JANELA_SEGUNDOS = 900;

    /** Folgado: outra pessoa consegue bloquear a conta de alguém errando a senha dela de propósito. */
    public const SENHAS_POR_CONTA = 10;

    /** Mais baixo que o da senha: quem chega ao código já sabe a senha. */
    public const CODIGOS_POR_USUARIO = 5;

    /** Maior que os da conta: várias pessoas podem sair pelo mesmo IP. */
    public const POR_IP = 50;

    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('login_tentativas');
        $this->setEntityClass(LoginTentativa::class);
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');
    }

    /**
     * Conta uma senha digitada e diz se ela cabe nos limites. Vale o e-mail digitado, exista a conta ou não.
     *
     * @param string $ip
     * @param string $email Já em minúsculas e sem espaços.
     * @return bool
     */
    public function registrarSenha(string $ip, string $email): bool
    {
        return $this->contar([
            $this->chave('senha_ip', $ip) => self::POR_IP,
            $this->chave('senha_conta', $email) => self::SENHAS_POR_CONTA,
        ], self::JANELA_SEGUNDOS);
    }

    /**
     * A senha estava certa, ou foi trocada: a contagem da conta recomeça.
     *
     * @param string $email O da conta autenticada, nunca o digitado: senão alguém logado zeraria a contagem
     *   de outra pessoa.
     * @param string|null $ip Devolve também a última tentativa deste IP.
     * @return void
     */
    public function liberarSenha(string $email, ?string $ip = null): void
    {
        $this->liberar($this->chave('senha_conta', $email), $ip === null ? null : $this->chave('senha_ip', $ip));
    }

    /**
     * Conta um código do segundo fator e diz se ele cabe nos limites.
     *
     * @param string $ip
     * @param int $userId
     * @return bool
     */
    public function registrarCodigo(string $ip, int $userId): bool
    {
        return $this->contar([
            $this->chave('codigo_ip', $ip) => self::POR_IP,
            $this->chave('codigo_usuario', (string)$userId) => self::CODIGOS_POR_USUARIO,
        ], self::JANELA_SEGUNDOS);
    }

    /**
     * O código estava certo.
     *
     * @param int $userId
     * @param string $ip
     * @return void
     */
    public function liberarCodigo(int $userId, string $ip): void
    {
        $this->liberar($this->chave('codigo_usuario', (string)$userId), $this->chave('codigo_ip', $ip));
    }

    /**
     * Do IP sai só a última tentativa: um login certo não apaga os erros nas contas dos outros.
     *
     * @param string $chaveConta
     * @param string|null $chaveIp
     * @return void
     */
    private function liberar(string $chaveConta, ?string $chaveIp): void
    {
        $this->deleteAll(['chave' => $chaveConta]);
        if ($chaveIp === null) {
            return;
        }

        $ultima = $this->find()->where(['chave' => $chaveIp])->orderByDesc('id')->first();
        if ($ultima instanceof LoginTentativa) {
            $this->deleteAll(['id' => $ultima->id]);
        }
    }
}
