<?php
declare(strict_types=1);

namespace App\Http\Session;

use Cake\Http\Session\DatabaseSession;
use Cake\I18n\DateTime;
use SessionUpdateTimestampHandlerInterface;

/**
 * A sessão no banco, para requisições ao mesmo tempo. O `DatabaseSession` do CakePHP não tem trava e
 * regrava a sessão inteira no fim de toda requisição, como ela estava no começo: uma mais lenta perdia
 * o que outra gravou no meio tempo, como a mensagem (Flash) da próxima tela.
 *
 * Aqui:
 * - a requisição que só leu a sessão renova a validade, e nada mais;
 * - a que mudou regrava o conteúdo todo, como antes: a ação demorada que grava na sessão deve
 *   fechá-la antes da parte demorada (`Session::close()`);
 * - a sessão encerrada continua encerrada, e um id sem registro no banco não é aceito
 *   (`validateId()`, de que o `session.use_strict_mode` depende): o PHP cria outro.
 *
 * A ação que apaga a sessão do próprio navegador (a troca da própria senha) e ainda deixa uma mensagem
 * chama antes disso o `logout()` do Authentication: a mensagem fica numa sessão nova.
 */
class SessaoNoBanco extends DatabaseSession implements SessionUpdateTimestampHandlerInterface
{
    /**
     * A hora do último acesso, que o CakePHP grava em todo início de sessão, sempre a primeira chave.
     */
    private const HORA_DO_ACESSO = '/^Config\|a:1:\{s:4:"time";i:\d+;\}/';

    /**
     * O que esta requisição leu do banco, pelo id da sessão.
     *
     * @var array<string, string>
     */
    private array $lidas = [];

    /**
     * O conteúdo já lido na conferência do id, que o read() logo depois aproveita: outra consulta
     * poderia não achar mais a sessão, e esta requisição passaria por uma sessão nova.
     *
     * @var array<string, string>
     */
    private array $conferidas = [];

    /**
     * Se há uma sessão gravada com o id do cookie.
     *
     * @param string $id
     * @return bool
     */
    public function validateId(string $id): bool
    {
        $this->conferidas[$id] = $this->ler($id);

        return $this->conferidas[$id] !== '';
    }

    /**
     * @param string $id
     * @return string
     */
    public function read(string $id): string
    {
        $dados = $this->conferidas[$id] ?? $this->ler($id);
        unset($this->conferidas[$id]);

        return $this->lidas[$id] = $dados;
    }

    /**
     * @param string $id
     * @param string $data
     * @return bool
     */
    public function write(string $id, string $data): bool
    {
        $lida = $this->lidas[$id] ?? '';
        if ($lida === '') {
            return parent::write($id, $data);
        }

        $agora = DateTime::now();
        $campos = ['expires' => $agora->getTimestamp() + $this->_timeout, 'modified' => $agora];
        if ($this->semHora($lida) !== $this->semHora($data)) {
            $campos['data'] = $data;
        }
        $chave = $this->chave();
        if ($this->_table->updateAll($campos, [$chave => $id, 'data IS NOT' => null]) === 0) {
            // Encerrada por outra requisição. O SessionsKawMiddleware desta pode ter criado o registro
            // de novo, sem conteúdo: sem validade, ele nunca seria apagado.
            $this->_table->deleteAll([$chave => $id, 'data IS' => null]);
        }

        return true;
    }

    /**
     * O PHP a chama no lugar do write() quando o conteúdo é idêntico ao lido (`session.lazy_write`).
     *
     * @param string $id
     * @param string $data
     * @return bool
     */
    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    /**
     * O conteúdo gravado, com a hora do último acesso tirada da validade (`expires`), que é o que a
     * requisição sem mudança renova. Vazio sem o registro, ou com um que ainda não tem conteúdo.
     *
     * @param string $id
     * @return string
     */
    private function ler(string $id): string
    {
        $registro = $this->_table->unhydratedFind()
            ->select(['data', 'expires'])
            ->where([$this->chave() => $id])
            ->first();
        $dados = $registro['data'] ?? '';
        // O tipo binário vem como stream.
        $dados = is_resource($dados) ? (string)stream_get_contents($dados) : (string)$dados;

        $expira = $registro['expires'] ?? null;
        if ($expira === null) {
            return $dados;
        }
        $hora = sprintf('Config|a:1:{s:4:"time";i:%d;}', $expira - $this->_timeout);

        return (string)preg_replace(self::HORA_DO_ACESSO, $hora, $dados);
    }

    /**
     * @param string $dados
     * @return string
     */
    private function semHora(string $dados): string
    {
        return (string)preg_replace(self::HORA_DO_ACESSO, '', $dados);
    }

    /**
     * @return string
     */
    private function chave(): string
    {
        $chave = $this->_table->getPrimaryKey();

        return is_array($chave) ? $chave[0] : $chave;
    }
}
