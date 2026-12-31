<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\Auditoria;
use App\Model\Entity\User;
use Cake\I18n\I18n;
use Cake\TestSuite\TestCase;

/**
 * @uses \App\Model\Entity\Auditoria
 */
class AuditoriaTest extends TestCase
{
    /**
     * @return void
     */
    public function testDescricaoUsuarioComUsuarioCarregado(): void
    {
        $auditoria = new Auditoria(['usuario_id' => 1, 'user' => new User(['id' => 1, 'username' => 'fulano'])]);

        $this->assertSame('fulano', $auditoria->descricaoUsuario());
    }

    /**
     * @return void
     */
    public function testDescricaoUsuarioSemLogin(): void
    {
        $auditoria = new Auditoria(['usuario_id' => null, 'user' => null]);

        $this->assertSame('Sem usuário autenticado', $auditoria->descricaoUsuario());
    }

    /**
     * @return void
     */
    public function testDescricaoUsuarioExcluido(): void
    {
        $auditoria = new Auditoria(['usuario_id' => 7, 'user' => null]);

        $this->assertSame('Usuário excluído (#7)', $auditoria->descricaoUsuario());
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        I18n::setLocale('pt_BR');
        parent::tearDown();
    }

    /**
     * O banco guarda `criacao`, `user`...; a tela mostra o texto no idioma da instalação.
     *
     * @return void
     */
    public function testDescricaoDoContextoEDaAcao(): void
    {
        $contextos = [
            'entrada' => ['Entrada', 'Entrada'],
            'categoria' => ['Categoria', 'Categoría'],
            'user' => ['Usuário', 'Usuario'],
            'configuracao' => ['Configuração', 'Configuración'],
            'recuperacao_administrador' => ['Recuperação de administrador', 'Recuperación de administrador'],
        ];
        $acoes = [
            'criacao' => ['Criação', 'Creación'],
            'edicao' => ['Edição', 'Edición'],
            'exclusao' => ['Exclusão', 'Eliminación'],
            'geracao' => ['Geração', 'Generación'],
            'cancelamento' => ['Cancelamento', 'Cancelación'],
            'conclusao' => ['Conclusão', 'Finalización'],
            'recuperacao_administrador' => ['Recuperação de administrador', 'Recuperación de administrador'],
        ];

        foreach (['pt_BR', 'es'] as $indice => $idioma) {
            I18n::setLocale($idioma);
            foreach ($contextos as $contexto => $textos) {
                $this->assertSame($textos[$indice], (new Auditoria(['contexto' => $contexto]))->descricaoContexto());
            }
            foreach ($acoes as $acao => $textos) {
                $this->assertSame($textos[$indice], (new Auditoria(['acao' => $acao]))->descricaoAcao());
            }
        }
    }

    /**
     * Um plugin pode auditar outras tabelas, com nomes que o core não conhece.
     *
     * @return void
     */
    public function testValorDesconhecidoSaiComoFoiGravado(): void
    {
        $auditoria = new Auditoria([
            'contexto' => 'licenca',
            'acao' => 'renovacao',
            'alteracoes' => ['plano' => ['antes' => '', 'depois' => '']],
        ]);

        $this->assertSame('Licenca', $auditoria->descricaoContexto());
        $this->assertSame('Renovacao', $auditoria->descricaoAcao());
        $this->assertSame(['Plano'], $auditoria->camposAlterados());
    }

    /**
     * @return void
     */
    public function testCamposAlterados(): void
    {
        $valores = ['antes' => '', 'depois' => ''];
        $alteracoes = ['username' => $valores, 'password' => $valores];
        $entrada = new Auditoria(['contexto' => 'entrada', 'alteracoes' => $alteracoes]);
        $user = new Auditoria(['contexto' => 'user', 'alteracoes' => $alteracoes]);

        $this->assertSame(['Usuário', 'Senha'], $entrada->camposAlterados());
        $this->assertSame(['Nome', 'Senha'], $user->camposAlterados(), 'No usuário, `username` é o nome.');
        $this->assertSame([], (new Auditoria(['contexto' => 'user', 'alteracoes' => null]))->camposAlterados());

        I18n::setLocale('es');
        $this->assertSame(['Usuario', 'Contraseña'], $entrada->camposAlterados());
        $this->assertSame(['Nombre', 'Contraseña'], $user->camposAlterados());
    }

    /**
     * Uma coluna sem rótulo apareceria na tela com o nome interno (ex.: `Tfa_secret`).
     *
     * @return void
     */
    public function testTodaColunaAuditadaTemRotulo(): void
    {
        $tabelas = [
            'entrada' => 'Entradas',
            'categoria' => 'Categorias',
            'user' => 'Users',
            'configuracao' => 'Configuracoes',
            'recuperacao_administrador' => 'LinksRecuperacaoAdministrador',
        ];
        $iguaisAoRotulo = ['link', 'valor', 'chave', 'nome'];

        foreach ($tabelas as $contexto => $tabela) {
            $colunas = $this->getTableLocator()->get($tabela)->getSchema()->columns();
            $colunas = array_diff($colunas, ['id', 'created', 'modified'], $iguaisAoRotulo);
            foreach ($colunas as $coluna) {
                $auditoria = new Auditoria(['contexto' => $contexto, 'alteracoes' => [$coluna => []]]);
                $this->assertNotSame([ucfirst($coluna)], $auditoria->camposAlterados(), "{$tabela}.{$coluna}");
            }
        }
    }
}
