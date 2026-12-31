<?php
declare(strict_types=1);

namespace App\Test\TestCase\I18n;

use Cake\I18n\Parser\PoFileParser;
use Cake\TestSuite\TestCase;
use FilesystemIterator;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Toda frase do core que passa pela tradução tem espanhol em resources/locales/es/default.po.
 */
class CatalogoEspanholTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../../../';

    /**
     * As chamadas cujo primeiro argumento é traduzido: na hora, ou depois pelos elements de flash.
     */
    private const FUNCOES = ['__', '__n'];
    private const METODOS_FLASH = ['success', 'error', 'warning', 'set'];

    /**
     * @return void
     */
    public function testTodaFraseDoCodigoTemEspanhol(): void
    {
        $catalogo = (new PoFileParser())->parse(self::RAIZ . 'resources/locales/es/default.po');
        $faltando = [];
        $total = 0;
        foreach ([self::RAIZ . 'src', self::RAIZ . 'templates'] as $pasta) {
            foreach ($this->arquivosPhp($pasta) as $arquivo) {
                foreach ($this->frases((string)file_get_contents($arquivo)) as $frase) {
                    $total++;
                    if (!isset($catalogo[$frase])) {
                        $faltando[] = str_replace(self::RAIZ, '', $arquivo) . ': ' . $frase;
                    }
                }
            }
        }

        $this->assertGreaterThan(200, $total, 'O teste deixou de encontrar as frases.');
        $this->assertSame([], $faltando);
    }

    /**
     * Os marcadores ({0}, {1}...) da tradução são os do original.
     *
     * @return void
     */
    public function testMarcadoresIguaisNosDoisIdiomas(): void
    {
        $catalogo = (string)file_get_contents(self::RAIZ . 'resources/locales/es/default.po');
        preg_match_all('/^msgid "(.+)"\nmsgstr "(.*)"$/m', $catalogo, $entradas, PREG_SET_ORDER);

        $this->assertNotEmpty($entradas);
        foreach ($entradas as [, $original, $traducao]) {
            $this->assertNotSame('', $traducao, $original);
            $this->assertEqualsCanonicalizing($this->marcadores($original), $this->marcadores($traducao), $original);
        }
    }

    /**
     * @param string $pasta
     * @return array<string>
     */
    private function arquivosPhp(string $pasta): array
    {
        $arquivos = [];
        $iterador = new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator($iterador) as $arquivo) {
            if (str_ends_with((string)$arquivo, '.php')) {
                $arquivos[] = (string)$arquivo;
            }
        }

        return $arquivos;
    }

    /**
     * O primeiro argumento de cada chamada, quando é um texto fixo (as partes unidas por `.` são juntadas).
     *
     * @param string $codigo
     * @return array<string>
     */
    private function frases(string $codigo): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($codigo), fn(PhpToken $t): bool => !$t->isIgnorable()));
        $frases = [];
        foreach ($tokens as $i => $token) {
            if (!$this->traduz($tokens, $i)) {
                continue;
            }

            $frase = '';
            $j = $i + 2;
            while ($tokens[$j]->id === T_CONSTANT_ENCAPSED_STRING) {
                $frase .= stripslashes(substr($tokens[$j]->text, 1, -1));
                if ($tokens[$j + 1]->text !== '.') {
                    break;
                }
                $j += 2;
            }
            if ($frase !== '') {
                $frases[] = $frase;
            }
        }

        return $frases;
    }

    /**
     * @param array<int, \PhpToken> $tokens
     * @param int $i
     * @return bool
     */
    private function traduz(array $tokens, int $i): bool
    {
        if (!$tokens[$i]->is(T_STRING) || ($tokens[$i + 1]->text ?? '') !== '(') {
            return false;
        }
        if (in_array($tokens[$i]->text, self::FUNCOES, true)) {
            return true;
        }

        return in_array($tokens[$i]->text, self::METODOS_FLASH, true) && ($tokens[$i - 2]->text ?? '') === 'Flash';
    }

    /**
     * @param string $texto
     * @return array<string>
     */
    private function marcadores(string $texto): array
    {
        preg_match_all('/\{\d+\}/', $texto, $achados);

        return $achados[0];
    }
}
