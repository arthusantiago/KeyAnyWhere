<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\Session;
use Cake\I18n\I18n;
use Cake\TestSuite\TestCase;

/**
 * @uses \App\Model\Entity\Session
 */
class SessionTest extends TestCase
{
    /**
     * @return void
     */
    protected function tearDown(): void
    {
        I18n::setLocale('pt_BR');
        parent::tearDown();
    }

    /**
     * @return void
     */
    public function testNavegadorESistemaConhecidos(): void
    {
        $sessao = new Session(['user_agent' => 'Mozilla/5.0 (X11; Linux x86_64) Gecko/20100101 Firefox/140.0']);

        $this->assertSame('Firefox', $sessao->navegador);
        $this->assertSame('Linux', $sessao->sistema_operacional);
    }

    /**
     * @return void
     */
    public function testNavegadorESistemaDesconhecidos(): void
    {
        $sessao = new Session(['user_agent' => 'curl/8.0']);
        $this->assertSame('Desconhecido', $sessao->navegador);
        $this->assertSame('Desconhecido', $sessao->sistema_operacional);

        I18n::setLocale('es');
        $sessao = new Session(['user_agent' => 'curl/8.0']);
        $this->assertSame('Desconocido', $sessao->navegador);
        $this->assertSame('Desconocido', $sessao->sistema_operacional);
    }
}
