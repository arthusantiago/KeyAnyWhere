<?php
declare(strict_types=1);

namespace App\Command;

use App\Criptografia\TrocaChave;
use App\Model\Entity\Categoria;
use App\Model\Entity\Entrada;
use App\Model\Entity\User;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use RuntimeException;
use function Cake\Core\env;
use function Cake\I18n\__;

/**
 * `bin/cake trocar_chave`: cifra o cofre de novo com outra KEY_CRIPTOGRAFIC.
 *
 * As chaves chegam só por variável de ambiente, nunca como argumento, que ficaria no histórico do shell e na
 * lista de processos.
 */
class TrocarChaveCommand extends Command
{
    /**
     * Tudo o que o banco guarda criptografado. Um campo fora daqui fica ilegível depois da troca.
     *
     * @return array<string, array<string>>
     */
    public static function camposCriptografados(): array
    {
        return [
            'categorias' => Categoria::camposCriptografados(),
            'entradas' => Entrada::camposCriptografados(),
            'users' => User::camposCriptografados(),
        ];
    }

    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'trocar_chave';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return __('Cifra o cofre de novo com outra KEY_CRIPTOGRAFIC.');
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return parent::buildOptionParser($parser)
            ->setDescription([
                static::getDescription(),
                '',
                __('Lê a chave atual de KEY_CRIPTOGRAFIC e a nova de KEY_CRIPTOGRAFIC_NOVA. Faça um backup do banco '
                . 'e tire a aplicação do ar antes. Depois, ponha a chave nova em KEY_CRIPTOGRAFIC e guarde a '
                . 'antiga enquanto existir um backup feito com ela.'),
                '',
                __('Gerar uma chave:') . " php -r 'echo sodium_bin2hex(sodium_crypto_secretbox_keygen());'",
            ])
            ->addOption('conferir', [
                'help' => __(
                    'Só confere se tudo abre com a chave atual (ou com a nova, se informada), sem mudar nada.',
                ),
                'boolean' => true,
            ]);
    }

    /**
     * @param \Cake\Console\Arguments $args
     * @param \Cake\Console\ConsoleIo $io
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $conexao = ConnectionManager::get('default');
        assert($conexao instanceof Connection);
        $nova = (string)env('KEY_CRIPTOGRAFIC_NOVA');

        try {
            $troca = new TrocaChave(
                $conexao,
                static::camposCriptografados(),
                (string)env('KEY_CRIPTOGRAFIC'),
                $nova === '' ? null : $nova,
            );
            $conferir = (bool)$args->getOption('conferir');
            $total = $conferir ? $troca->conferir() : $troca->trocar();
        } catch (RuntimeException $ex) {
            $io->err($ex->getMessage());
            $io->err(__('Nada foi alterado.'));

            return static::CODE_ERROR;
        }

        // Como texto: um inteiro sairia com separador de milhar.
        $quantidades = [(string)$total['atual'], (string)$total['nova']];
        $io->out($conferir
            ? __('Abrem com a chave atual: {0}. Com a nova: {1}.', $quantidades)
            : __('Trocados: {0}. Já estavam com a chave nova: {1}.', $quantidades));

        return static::CODE_SUCCESS;
    }
}
