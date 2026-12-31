<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Controller\PagesController;
use App\Log\Seguranca;
use App\Model\Table\AuditoriasTable;
use App\Model\Table\EventosSegurancaTable;
use Cake\I18n\DateTime;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Home ("Minha Segurança"): visível para todo usuário logado.
 *
 * @uses \App\Controller\PagesController::home()
 */
class PagesHomeTest extends TestCase
{
    use IntegrationTestTrait;
    use CsrfTestTrait;
    use AuthenticatedTestTrait;

    /**
     * Fixtures
     *
     * @var array<string>
     */
    protected array $fixtures = [
        'app.Users',
        'app.Sessions',
        'app.Auditorias',
        'app.EventosSeguranca',
    ];

    /**
     * @param \Cake\I18n\DateTime|null $criado O `created` do registro (padrão: agora).
     * @return int O id do registro.
     */
    private function criaRegistroAuditoria(?DateTime $criado = null): int
    {
        $auditorias = $this->fetchTable(AuditoriasTable::class);
        $auditoria = $auditorias->newEntity([
            'contexto' => 'entrada',
            'id_entidade' => 1,
            'acao' => 'criacao',
            'usuario_id' => 1,
            'alteracoes' => ['titulo' => ['antes' => '', 'depois' => '']],
        ]);
        if ($criado !== null) {
            // O TimestampBehavior não sobrescreve um `created` já definido.
            $auditoria->set('created', $criado);
        }
        $auditorias->saveOrFail($auditoria);

        return (int)$auditoria->get('id');
    }

    /**
     * @param string $evento
     * @param \Cake\I18n\DateTime $criado
     * @return void
     */
    private function criaEventoSeguranca(string $evento, DateTime $criado): void
    {
        $eventos = $this->fetchTable(EventosSegurancaTable::class);
        $registro = $eventos->newEntity(['evento' => $evento, 'nivel' => 'notice', 'usuario_id' => 1]);
        $registro->set('created', $criado);
        $eventos->saveOrFail($registro);
    }

    /**
     * RN: todos os usuários veem as últimas alterações da Auditoria, com o link para a lista
     * completa e para o detalhe.
     *
     * @return void
     */
    public function testUsuarioComumVeUltimasAlteracoesComLinks(): void
    {
        $this->criaRegistroAuditoria();

        $this->loginAsNonRootUser();
        $this->get('/');

        $this->assertResponseOk();
        $this->assertResponseContains('Últimas alterações');
        $this->assertResponseContains('Entrada (criação) por usuario.fixture');
        $this->assertResponseContains('/auditorias/view/');
        $this->assertResponseContains('Lista completa');
    }

    /**
     * Sem registros, a home diz isso em vez de uma lista vazia.
     *
     * @return void
     */
    public function testSemAlteracoesMostraAviso(): void
    {
        $this->loginAsUser();
        $this->get('/');

        $this->assertResponseOk();
        $this->assertResponseContains('Nenhuma alteração nos últimos 7 dias.');
        $this->assertResponseContains('Nenhum evento de segurança nos últimos 7 dias.');
    }

    /**
     * A home não mostra mais as "Atividades suspeitas" (sistema de eventos removido) nem os IPs
     * bloqueados (funcionalidade removida).
     *
     * @return void
     */
    public function testHomeSemAtividadesSuspeitasNemIpsBloqueados(): void
    {
        $this->loginAsUser();
        $this->get('/');

        $this->assertResponseOk();
        $this->assertResponseNotContains('Atividades suspeitas');
        $this->assertResponseNotContains('IPs bloqueados');
        $this->assertResponseNotContains('/logs');
    }

    /**
     * RN: "Últimas alterações" mostra só as 7 mais recentes dos últimos 7 dias.
     *
     * @return void
     */
    public function testUltimasAlteracoesSaoAsSeteMaisRecentesDosUltimosSeteDias(): void
    {
        $antiga = $this->criaRegistroAuditoria(DateTime::now()->subDays(PagesController::HOME_DIAS)->subHours(1));
        $recentes = [];
        for ($i = 8; $i >= 1; $i--) {
            $recentes[] = $this->criaRegistroAuditoria(DateTime::now()->subHours($i));
        }

        $this->loginAsUser();
        $this->get('/');

        $this->assertResponseOk();
        $body = $this->_getBodyAsString();
        $this->assertSame(PagesController::HOME_QUANTIDADE, substr_count($body, '/auditorias/view/'));
        // A mais antiga das 8 recentes fica de fora pelo limite; a de 7 dias e 1 hora, pela janela.
        $this->assertStringNotContainsString('/auditorias/view/' . $recentes[0] . '"', $body);
        $this->assertStringNotContainsString('/auditorias/view/' . $antiga . '"', $body);
        $this->assertStringContainsString('/auditorias/view/' . $recentes[7] . '"', $body);
    }

    /**
     * RN: "Eventos de segurança" mostra só os 7 mais recentes dos últimos 7 dias.
     *
     * @return void
     */
    public function testEventosDeSegurancaSaoOsSeteMaisRecentesDosUltimosSeteDias(): void
    {
        $this->criaEventoSeguranca(Seguranca::XSS_DETECTADO, DateTime::now()->subDays(PagesController::HOME_DIAS)->subHours(1));
        for ($i = 8; $i >= 1; $i--) {
            $this->criaEventoSeguranca(Seguranca::LOGIN_CREDENCIAL_INVALIDA, DateTime::now()->subHours($i));
        }

        $this->loginAsUser();
        $this->get('/');

        $this->assertResponseOk();
        $body = $this->_getBodyAsString();
        $this->assertSame(PagesController::HOME_QUANTIDADE, substr_count($body, 'Login com senha incorreta'));
        $this->assertSame(PagesController::HOME_QUANTIDADE, substr_count($body, '>notice</span>'));
        $this->assertStringNotContainsString('Conteúdo malicioso bloqueado', $body);
    }
}
