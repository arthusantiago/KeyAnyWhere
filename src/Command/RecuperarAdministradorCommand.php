<?php
declare(strict_types=1);

namespace App\Command;

use App\Configuracao\EnderecoBase;
use App\Service\RecuperacaoAdministrador;
use App\Service\RecuperacaoAdministradorException;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use RuntimeException;
use function Cake\I18n\__;

/**
 * `bin/cake recuperar_administrador`: gera o link que devolve o acesso ao administrador que perdeu o segundo
 * fator. Quem roda comandos no servidor já é o dono da instalação, por isso o link sai na hora.
 */
class RecuperarAdministradorCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'recuperar_administrador';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return __('Gera um link para o administrador que perdeu o segundo fator cadastrar outro celular.');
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
                __('O link vale 1 hora e só uma vez; gerar outro invalida o anterior. Ele pede a senha atual do '
                . 'administrador ou, com --nova-senha, permite criar outra. Se o administrador entrar no sistema '
                . 'com o segundo fator antigo, o link deixa de valer.'),
            ])
            ->addArgument('email', ['help' => __('E-mail do administrador. Só é preciso se houver mais de um.')])
            ->addOption('email-novo', ['help' => __('Troca o e-mail do administrador antes de gerar o link.')])
            ->addOption('nova-senha', [
                'help' => __('O link permite criar outra senha: quem o tiver entra na conta.'),
                'boolean' => true,
            ])
            ->addOption('url', [
                'help' => __('Endereço da instalação (https://...). Sem ela, vale o APP_FULL_BASE_URL.'),
            ])
            ->addOption('cancelar', ['help' => __('Só cancela o link em aberto.'), 'boolean' => true]);
    }

    /**
     * @param \Cake\Console\Arguments $args
     * @param \Cake\Console\ConsoleIo $io
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $recuperacao = new RecuperacaoAdministrador();
        try {
            $args->getOption('cancelar')
                ? $this->cancelar($recuperacao, $args, $io)
                : $this->gerar($recuperacao, $args, $io);
        } catch (RuntimeException $ex) {
            $io->err($ex->getMessage());
            $io->err(__('Nada foi alterado.'));

            return static::CODE_ERROR;
        }

        return static::CODE_SUCCESS;
    }

    /**
     * @param \App\Service\RecuperacaoAdministrador $recuperacao
     * @param \Cake\Console\Arguments $args
     * @param \Cake\Console\ConsoleIo $io
     * @return void
     */
    private function gerar(RecuperacaoAdministrador $recuperacao, Arguments $args, ConsoleIo $io): void
    {
        $administrador = $recuperacao->administrador($args->getArgument('email'));
        $emailNovo = $args->getOption('email-novo');
        $novaSenha = (bool)$args->getOption('nova-senha');
        $url = $this->urlBase($args);

        $link = $recuperacao->gerarLink($administrador, is_string($emailNovo) ? $emailNovo : null, $novaSenha);

        $io->out(__('Administrador: {0}', $link->administrador->email));
        $io->out(__('Link: {0}', $link->endereco($url)));
        $io->out(__(
            'Vale até {0} ({1}), uma vez. O link anterior, se havia, não vale mais.',
            $link->expira->setTimezone(date_default_timezone_get())->format('d/m/Y H:i'),
            date_default_timezone_get(),
        ));
        $io->out($novaSenha
            ? __('Quem abrir o link cria outra senha e entra na conta: entregue-o só ao administrador.')
            : __('O link pede a senha atual. Se ela também foi perdida, rode de novo com --nova-senha.'));
    }

    /**
     * @param \App\Service\RecuperacaoAdministrador $recuperacao
     * @param \Cake\Console\Arguments $args
     * @param \Cake\Console\ConsoleIo $io
     * @return void
     */
    private function cancelar(RecuperacaoAdministrador $recuperacao, Arguments $args, ConsoleIo $io): void
    {
        if ($args->getOption('email-novo') !== null || $args->getOption('nova-senha')) {
            throw new RecuperacaoAdministradorException(__('Use --cancelar sem --email-novo nem --nova-senha.'));
        }

        $io->out($recuperacao->cancelar($recuperacao->administrador($args->getArgument('email')))
            ? __('Link cancelado.')
            : __('Não havia um link em aberto.'));
    }

    /**
     * @param \Cake\Console\Arguments $args
     * @return string
     */
    private function urlBase(Arguments $args): string
    {
        $informada = $args->getOption('url');
        if ($informada === null) {
            return EnderecoBase::configurado() ?? throw new RecuperacaoAdministradorException(
                __('Informe o endereço da instalação em --url (https://...) ou configure o APP_FULL_BASE_URL.'),
            );
        }

        return EnderecoBase::validar($informada) ?? throw new RecuperacaoAdministradorException(
            __('O endereço de --url precisa ser só https:// e o nome do servidor, como https://senhas.exemplo.com.'),
        );
    }
}
