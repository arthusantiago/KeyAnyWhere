<?php
declare(strict_types=1);

namespace App\Test\TestCase\I18n;

use App\Test\TestCase\Controller\AuthenticatedTestTrait;
use Cake\I18n\I18n;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use DOMDocument;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Os textos do JavaScript, traduzidos no servidor (templates/element/textosJs.php), e o idioma do HTML.
 */
class TextosJsTest extends TestCase
{
    use IntegrationTestTrait;
    use AuthenticatedTestTrait;

    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.Users',
        'app.Sessions',
        'app.Categorias',
        'app.Entradas',
        'app.Auditorias',
        'app.EventosSeguranca',
    ];

    private string $localeOriginal;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->localeOriginal = I18n::getLocale();
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        I18n::setLocale($this->localeOriginal);
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function telasProvider(): array
    {
        return [
            'layout default em português' => ['/categorias', 'pt_BR', 'pt-BR', 'Senha copiada'],
            'layout default em espanhol' => ['/categorias', 'es', 'es', 'Contraseña copiada'],
            'layout administrativo em português' => ['/users', 'pt_BR', 'pt-BR', 'Senha copiada'],
            'layout administrativo em espanhol' => ['/users', 'es', 'es', 'Contraseña copiada'],
        ];
    }

    /**
     * @param string $url
     * @param string $idioma
     * @param string $lang
     * @param string $senhaCopiada
     * @return void
     */
    #[DataProvider('telasProvider')]
    public function testTelaLevaOsTextosDoJsNoIdiomaDaInstalacao(
        string $url,
        string $idioma,
        string $lang,
        string $senhaCopiada,
    ): void {
        $textos = $this->textosDaTela($url, $idioma);

        $this->assertResponseContains('<html lang="' . $lang . '">');
        $this->assertSame($senhaCopiada, $textos['senhaCopiada']);
        // O JS troca o marcador pela quantidade.
        $this->assertStringContainsString('%d', $textos['buscaMinimoCaracteres']);
    }

    /**
     * Uma chave usada no JS e ausente do elemento apareceria crua para o usuário.
     *
     * @return void
     */
    public function testChavesDoJsSaoAsDoElemento(): void
    {
        $usadas = [];
        foreach ((array)glob(__DIR__ . '/../../../webroot/js/*.js') as $arquivo) {
            preg_match_all("/textoJs\\('([^']+)'\\)/", (string)file_get_contents((string)$arquivo), $achados);
            $usadas = [...$usadas, ...$achados[1]];
        }
        $usadas = array_values(array_unique($usadas));

        $this->assertNotEmpty($usadas);
        $this->assertEqualsCanonicalizing($usadas, array_keys($this->textosDaTela('/categorias', 'pt_BR')));
    }

    /**
     * @param string $url
     * @param string $idioma
     * @return array<string, string>
     */
    private function textosDaTela(string $url, string $idioma): array
    {
        $this->loginAsUser();
        I18n::setLocale($idioma);
        $this->get($url);
        $this->assertResponseOk();

        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $this->_response?->getBody(), LIBXML_NOERROR);
        $elemento = $dom->getElementById('textos-js');
        $this->assertNotNull($elemento);

        // Como o `dataset` do navegador: data-senha-copiada vira senhaCopiada.
        $textos = [];
        foreach ($elemento->attributes as $atributo) {
            if (str_starts_with($atributo->nodeName, 'data-')) {
                $chave = lcfirst(str_replace('-', '', ucwords(substr($atributo->nodeName, 5), '-')));
                $textos[$chave] = (string)$atributo->nodeValue;
            }
        }

        return $textos;
    }
}
