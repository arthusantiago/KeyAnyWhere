<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     0.2.9
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App\Controller;

use App\Model\Table\AuditoriasTable;
use App\Model\Table\EventosSegurancaTable;
use App\Model\Table\SessionsTable;
use Cake\Core\Configure;
use Cake\I18n\DateTime;

/**
 * Static content controller
 *
 * This controller will render views from templates/Pages/
 *
 * @link https://book.cakephp.org/4/en/controllers/pages-controller.html
 */
class PagesController extends AppController
{
    /**
     * Quantos registros de cada bloco ("Últimas alterações" e "Eventos de segurança") a home mostra.
     */
    public const HOME_QUANTIDADE = 7;

    /**
     * Janela, em dias, dos registros mostrados na home: mais antigos só nas telas de lista completa.
     */
    public const HOME_DIAS = 7;

    /**
     * Home page.
     *
     * @return void
     */
    public function home()
    {
        // `created` é gravado no fuso do app (TimestampBehavior), o mesmo do DateTime::now().
        $desde = DateTime::now()->subDays(self::HOME_DIAS);

        // Últimas alterações da trilha de auditoria, para todos os usuários.
        $ultimasAlteracoes = $this->fetchTable(AuditoriasTable::class)
            ->find()
            ->contain(['Users'])
            ->where(['Auditorias.created >=' => $desde])
            ->orderByDesc('Auditorias.created')
            ->orderByDesc('Auditorias.id')
            ->limit(self::HOME_QUANTIDADE)
            ->all();

        // Últimos eventos de segurança, de todos os usuários.
        $ultimosEventos = $this->fetchTable(EventosSegurancaTable::class)
            ->find('recentes')
            ->where(['EventosSeguranca.created >=' => $desde])
            ->limit(self::HOME_QUANTIDADE)
            ->all();
        $diasHome = self::HOME_DIAS;

        $sessoes = (new SessionsTable())
            ->find('all')
            ->select(['expires', 'created', 'user_agent'])
            ->contain(['Users' => ['fields' => ['username']]])
            ->orderByDesc('sessions.created');

        $sessoesAtivas = [];
        $timeout = Configure::read('Session.timeout');
        foreach ($sessoes as $sessao) {
            if ($sessao->user && $sessao->estaAtiva($timeout)) {
                $sessoesAtivas[] = $sessao;
            }
        }

        $this->set(compact('ultimasAlteracoes', 'ultimosEventos', 'sessoesAtivas', 'diasHome'));
    }
}
