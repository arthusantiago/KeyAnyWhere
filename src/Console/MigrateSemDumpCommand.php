<?php
declare(strict_types=1);

namespace App\Console;

use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Migrations\Command\MigrateCommand;

/**
 * `migrations migrate` sem o dump do schema (`--no-lock` sempre ligado).
 *
 * Depois de migrar, o comando do plugin grava `config/Migrations/schema-dump-<conexão>.lock`, que só
 * serve ao `bake migration_diff` (desenvolvimento). Em produção a pasta do código é somente leitura
 * para quem roda a CLI (`www-data`): as migrations eram aplicadas, mas o comando terminava com erro ao
 * gravar o arquivo. `Application::pluginConsole()` registra esta classe no lugar da do plugin fora do
 * ambiente de desenvolvimento.
 *
 * Fica em `App\\Console`, e não em `App\\Command`: a descoberta automática de comandos lê `src/Command/` e
 * registraria esta classe com o nome herdado (`migrations migrate`) também em desenvolvimento.
 */
class MigrateSemDumpCommand extends MigrateCommand
{
    /**
     * @inheritDoc
     */
    protected function executeMigrations(Arguments $args, ConsoleIo $io): ?int
    {
        return parent::executeMigrations(self::semDump($args), $io);
    }

    /**
     * Os mesmos argumentos, com a opção `no-lock` ligada.
     *
     * O `migrations migrate` não tem argumentos posicionais, só opções.
     *
     * @param \Cake\Console\Arguments $args Argumentos recebidos.
     * @return \Cake\Console\Arguments
     */
    public static function semDump(Arguments $args): Arguments
    {
        return new Arguments($args->getArguments(), ['no-lock' => true] + $args->getOptions(), []);
    }
}
