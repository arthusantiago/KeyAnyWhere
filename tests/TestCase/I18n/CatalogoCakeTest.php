<?php
declare(strict_types=1);

namespace App\Test\TestCase\I18n;

use App\Model\Custom\ValidatorKaw;
use Cake\I18n\I18n;
use Cake\I18n\Parser\PoFileParser;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

/**
 * Os textos do próprio CakePHP (resources/locales/<idioma>/cake.po).
 */
class CatalogoCakeTest extends TestCase
{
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
     * As traduções de cada frase; no plural, uma por forma.
     *
     * @param string $idioma
     * @return array<string, array<string>>
     */
    private function catalogo(string $idioma): array
    {
        $mensagens = (new PoFileParser())->parse(dirname(__DIR__, 3) . "/resources/locales/{$idioma}/cake.po");

        return array_map(fn(array $mensagem): array => (array)$mensagem['_context'][''], $mensagens);
    }

    /**
     * @param string $texto
     * @return array<string> Os marcadores (`{0}`, `%s`), em ordem.
     */
    private function marcadores(string $texto): array
    {
        preg_match_all('/\{\d+\}|%s/', $texto, $marcadores);
        sort($marcadores[0]);

        return $marcadores[0];
    }

    /**
     * @return void
     */
    public function testOsDoisIdiomasTemAsMesmasFrases(): void
    {
        $this->assertSame(array_keys($this->catalogo('pt_BR')), array_keys($this->catalogo('es')));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function idiomasProvider(): array
    {
        return ['português' => ['pt_BR'], 'espanhol' => ['es']];
    }

    /**
     * Toda frase tem tradução, com os mesmos marcadores do original.
     *
     * @param string $idioma
     * @return void
     */
    #[DataProvider('idiomasProvider')]
    public function testMarcadoresPreservados(string $idioma): void
    {
        foreach ($this->catalogo($idioma) as $original => $traducoes) {
            foreach ($traducoes as $traducao) {
                $this->assertNotSame('', $traducao, $original);
                $this->assertSame($this->marcadores($original), $this->marcadores($traducao), $original);
            }
        }
    }

    /**
     * O CakePHP usa estes catálogos, com o plural.
     *
     * @return void
     */
    public function testOCakeUsaOsCatalogos(): void
    {
        I18n::setLocale('es');
        $this->assertSame('No encontrado', __d('cake', 'Not Found'));
        $this->assertSame('1 día', __dn('cake', '{0} day', '{0} days', 1, 1));
        $this->assertSame('2 días', __dn('cake', '{0} day', '{0} days', 2, 2));

        I18n::setLocale('pt_BR');
        $this->assertSame('Não encontrado', __d('cake', 'Not Found'));
        $this->assertSame('1 dia', __dn('cake', '{0} day', '{0} days', 1, 1));
        $this->assertSame('2 dias', __dn('cake', '{0} day', '{0} days', 2, 2));
    }

    /**
     * Uma frase que não é do CakePHP é procurada no catálogo do core (as páginas de erro contam com isso).
     *
     * @return void
     */
    public function testFraseDoCoreEhProcuradaNoCatalogoDefault(): void
    {
        I18n::setLocale('es');

        $this->assertSame('Guardar', __d('cake', 'Salvar'));
        $this->assertSame("Sem tradução {x} 'y", __d('cake', "Sem tradução {x} 'y"));
    }

    /**
     * A mensagem padrão do checkXSS() também é traduzida.
     *
     * @return void
     */
    public function testMensagemPadraoDoCheckXssEmEspanhol(): void
    {
        I18n::setLocale('es');
        $validator = new ValidatorKaw();
        $validator->checkXSS('nome');

        $this->assertSame(
            'Se detectó una cadena maliciosa de tipo XSS',
            $validator->field('nome')->rule('checkXSS')?->get('message'),
        );
    }
}
