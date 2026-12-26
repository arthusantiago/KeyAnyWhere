<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Criptografia\Criptografia;
use App\Criptografia\DescriptografiaException;
use function Cake\I18n\__;

/**
 * Leitura dos campos guardados criptografados.
 *
 * Os métodos `*Descrip()` lançam DescriptografiaException num dado ilegível, e servem ao que usa o valor
 * (formulário, clipboard). Os `*Exibicao()` trocam o dado ilegível por um aviso, e servem às listagens, que não
 * podem cair por causa de um registro. Nunca use um `*Exibicao()` como valor de um campo de formulário.
 */
trait CamposCriptografadosTrait
{
    /**
     * Os campos guardados criptografados.
     *
     * @return array<string>
     */
    abstract protected static function camposCriptografados(): array;

    /**
     * Os campos que têm dado e não podem ser descriptografados. A edição não abre nem grava com algum deles:
     * o formulário reenvia todos os campos, e salvar perderia o dado, que volta a ser legível se a causa for a
     * chave errada.
     *
     * @return array<string>
     */
    public function camposIlegiveis(): array
    {
        return array_values(array_filter(
            static::camposCriptografados(),
            fn(string $campo): bool => $this->leCampo($campo) === null,
        ));
    }

    /**
     * O texto do campo; vazio se não há nada guardado.
     *
     * @param string $campo
     * @return string
     * @throws \App\Criptografia\DescriptografiaException
     */
    protected function descriptografaCampo(string $campo): string
    {
        $guardado = $this->get($campo);

        return is_string($guardado) && $guardado !== '' ? Criptografia::descriptografar($guardado) : '';
    }

    /**
     * O texto do campo para uma listagem, ou o aviso de que está ilegível.
     *
     * @param string $campo
     * @return string
     */
    protected function exibeCampo(string $campo): string
    {
        return $this->leCampo($campo) ?? __('(dado ilegível)');
    }

    /**
     * @param string $campo
     * @return string|null Nulo se o dado está ilegível.
     */
    private function leCampo(string $campo): ?string
    {
        try {
            return $this->descriptografaCampo($campo);
        } catch (DescriptografiaException) {
            return null;
        }
    }

    /**
     * Campos criptografados usam um nonce aleatório a cada save, então o
     * ciphertext muda mesmo quando o texto puro é o mesmo. Sem esse ajuste,
     * o isModified() padrão compararia texto puro recebido com o ciphertext
     * atual, sempre diferentes, e marcaria o campo como sujo mesmo sem
     * mudança real (o formulário de edição reenvia todos os campos, e o diff
     * salvo na auditoria listaria campos que não mudaram).
     *
     * Com o dado atual ilegível, a exceção impede a troca.
     *
     * @param string $field
     * @param mixed $value
     * @return bool
     */
    protected function isModified(string $field, mixed $value): bool
    {
        if (
            is_string($value)
            && in_array($field, static::camposCriptografados(), true)
            && is_string($this->get($field))
            && $this->descriptografaCampo($field) === $value
        ) {
            return false;
        }

        return parent::isModified($field, $value);
    }
}
