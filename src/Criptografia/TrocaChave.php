<?php
declare(strict_types=1);

namespace App\Criptografia;

use Cake\Database\Connection;
use RuntimeException;
use SensitiveParameter;
use function Cake\I18n\__;

/**
 * Cifra de novo, com outra chave, tudo o que o banco guarda criptografado.
 *
 * Trabalha direto nas tabelas, sem o ORM: a troca não muda dado nenhum, então não vai para a auditoria nem
 * altera o `modified`.
 *
 * Um valor que já abre com a chave nova é mantido. Assim a troca pode ser repetida depois de uma interrupção.
 */
class TrocaChave
{
    /**
     * Quantos registros ilegíveis a mensagem de erro lista.
     */
    private const MAXIMO_LISTADO = 20;

    /**
     * @param \Cake\Database\Connection $conexao
     * @param array<string, array<string>> $campos Campos criptografados por tabela.
     * @param string $chaveAtual Em hexadecimal.
     * @param string|null $chaveNova Em hexadecimal; nulo só confere a chave atual.
     * @throws \RuntimeException Com uma chave inválida, ou com as duas iguais.
     */
    public function __construct(
        private readonly Connection $conexao,
        private readonly array $campos,
        #[SensitiveParameter] private readonly string $chaveAtual,
        #[SensitiveParameter] private readonly ?string $chaveNova = null,
    ) {
        if (!Criptografia::chaveValida($chaveAtual)) {
            throw new RuntimeException(__('A chave atual está ausente ou é inválida.'));
        }
        if ($chaveNova === null) {
            return;
        }
        if (!Criptografia::chaveValida($chaveNova)) {
            throw new RuntimeException(__('A chave nova é inválida.'));
        }
        if (strtolower($chaveNova) === strtolower($chaveAtual)) {
            throw new RuntimeException(__('A chave nova é igual à atual.'));
        }
    }

    /**
     * Abre todos os valores, sem mudar nada.
     *
     * @return array{atual: int, nova: int} Quantos valores abrem com cada chave.
     * @throws \App\Criptografia\DescriptografiaException Se algum valor não abre com nenhuma das chaves.
     */
    public function conferir(): array
    {
        $total = ['atual' => 0, 'nova' => 0];
        $ilegiveis = [];

        foreach ($this->campos as $tabela => $campos) {
            foreach ($this->linhas($tabela, $campos) as $linha) {
                foreach ($this->preenchidos($linha, $campos) as $campo => $cifrado) {
                    $aberto = $this->abre($cifrado);
                    if ($aberto === null) {
                        $ilegiveis[] = "{$tabela} #{$linha['id']} ({$campo})";
                        continue;
                    }
                    $total[$aberto['chave']]++;
                }
            }
        }

        if ($ilegiveis !== []) {
            throw new DescriptografiaException(__(
                '{0} valor(es) não abrem com a chave informada: {1}{2}',
                (string)count($ilegiveis),
                implode(', ', array_slice($ilegiveis, 0, self::MAXIMO_LISTADO)),
                count($ilegiveis) > self::MAXIMO_LISTADO ? '...' : '.',
            ));
        }

        return $total;
    }

    /**
     * Cifra com a chave nova tudo o que ainda está com a atual, numa única transação: ou troca tudo, ou nada.
     *
     * A aplicação precisa estar fora do ar: o bloqueio das tabelas segura quem grava durante a troca, mas
     * essa gravação seguiria depois dela, ainda com a chave antiga.
     *
     * @return array{atual: int, nova: int} O que `conferir()` encontrou antes da troca.
     * @throws \RuntimeException Sem a chave nova, com um valor ilegível ou se o gravado não confere.
     */
    public function trocar(): array
    {
        $chaveNova = $this->chaveNova;
        if ($chaveNova === null) {
            throw new RuntimeException(__('Informe a chave nova.'));
        }

        return $this->conexao->transactional(function () use ($chaveNova): array {
            $this->bloqueiaTabelas();
            $antes = $this->conferir();
            foreach ($this->campos as $tabela => $campos) {
                foreach ($this->linhas($tabela, $campos) as $linha) {
                    $this->trocaLinha($tabela, $linha, $campos, $chaveNova);
                }
            }

            return $antes;
        });
    }

    /**
     * @return void
     */
    private function bloqueiaTabelas(): void
    {
        $this->conexao->execute("SET LOCAL lock_timeout = '30s'");
        $this->conexao->execute(sprintf(
            'LOCK TABLE %s IN SHARE ROW EXCLUSIVE MODE',
            implode(', ', array_map($this->identificador(...), array_keys($this->campos))),
        ));
    }

    /**
     * @param string $tabela
     * @param array<string, mixed> $linha
     * @param array<string> $campos
     * @param string $chaveNova
     * @return void
     * @throws \RuntimeException Se o valor gravado não abre com a chave nova ou não é o mesmo.
     */
    private function trocaLinha(
        string $tabela,
        array $linha,
        array $campos,
        #[SensitiveParameter] string $chaveNova,
    ): void {
        $textos = [];
        foreach ($this->preenchidos($linha, $campos) as $campo => $cifrado) {
            $aberto = $this->abre($cifrado);
            if ($aberto !== null && $aberto['chave'] === 'atual') {
                $textos[$campo] = $aberto['texto'];
            }
        }
        if ($textos === []) {
            return;
        }

        $this->conexao->update(
            $tabela,
            array_map(fn(string $texto): string => Criptografia::criptografar($texto, $chaveNova), $textos),
            ['id' => $linha['id']],
        );

        // Lê de volta o que o banco guardou, antes de confirmar a transação.
        $gravada = $this->linhas($tabela, array_keys($textos), (int)$linha['id'])[0] ?? [];
        foreach ($textos as $campo => $texto) {
            if (Criptografia::descriptografar((string)($gravada[$campo] ?? ''), $chaveNova) !== $texto) {
                throw new RuntimeException(__(
                    'O valor gravado não confere: {0} #{1} ({2}).',
                    $tabela,
                    (string)$linha['id'],
                    $campo,
                ));
            }
        }
    }

    /**
     * @param string $tabela
     * @param array<string> $campos
     * @param int|null $id Nulo traz todas as linhas.
     * @return array<int, array<string, mixed>>
     */
    private function linhas(string $tabela, array $campos, ?int $id = null): array
    {
        $sql = sprintf(
            'SELECT id, %s FROM %s%s ORDER BY id',
            implode(', ', array_map($this->identificador(...), $campos)),
            $this->identificador($tabela),
            $id === null ? '' : ' WHERE id = :id',
        );

        return $this->conexao->execute($sql, $id === null ? [] : ['id' => $id])->fetchAll('assoc');
    }

    /**
     * Os campos da linha que têm algo guardado.
     *
     * @param array<string, mixed> $linha
     * @param array<string> $campos
     * @return array<string, string>
     */
    private function preenchidos(array $linha, array $campos): array
    {
        return array_filter(
            array_intersect_key($linha, array_flip($campos)),
            fn(mixed $valor): bool => is_string($valor) && $valor !== '',
        );
    }

    /**
     * @param string $cifrado
     * @return array{chave: 'atual'|'nova', texto: string}|null Nulo se nenhuma das chaves abre.
     */
    private function abre(string $cifrado): ?array
    {
        foreach (['atual' => $this->chaveAtual, 'nova' => $this->chaveNova] as $nome => $chave) {
            if ($chave === null) {
                continue;
            }
            try {
                return ['chave' => $nome, 'texto' => Criptografia::descriptografar($cifrado, $chave)];
            } catch (DescriptografiaException) {
                continue;
            }
        }

        return null;
    }

    /**
     * @param string $nome
     * @return string
     */
    private function identificador(string $nome): string
    {
        return $this->conexao->getDriver()->quoteIdentifier($nome);
    }
}
