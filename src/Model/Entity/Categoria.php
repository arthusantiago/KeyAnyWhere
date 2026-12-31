<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Criptografia\Criptografia;
use Cake\ORM\Entity;

/**
 * Categoria Entity
 *
 * @property int $id
 * @property string $nome
 * @property \Cake\I18n\DateTime $created
 * @property \Cake\I18n\DateTime $modified
 *
 * @property \App\Model\Entity\Entrada[] $entradas
 * @property int|null $posicao
 * @property int|null $quantidade_entradas Só com o finder `comQuantidadeEntradas`.
 */
class Categoria extends Entity
{
    use CamposCriptografadosTrait;

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array
     */
    protected array $_accessible = [
        'nome' => true,
        'created' => true,
        'modified' => true,
        'entradas' => true,
        'posicao' => true,
    ];

    /**
     * Mutator usado para criptografar o nome
     *
     * @access protected
     * @param string $textoPuro
     * @return string
     * @see \App\Model\Entity\Categoria::$nome
     */
    protected function _setNome(string $textoPuro): string
    {
        return Criptografia::criptografar($textoPuro);
    }

    /**
     * Retorna o nome descriptografado
     *
     * @access public
     * @return string
     */
    public function nomeDescrip(): string
    {
        return $this->descriptografaCampo('nome');
    }

    /**
     * Retorna o nome descriptografado, encurtado até o tamanho informado.
     *
     * @access public
     * @param int $tamanho
     * @return string
     */
    public function nomeEncurtado(int $tamanho = 35): string
    {
        $nome = $this->nomeExibicao();

        if (strlen($nome) > $tamanho) {
            $nome = substr($nome, 0, $tamanho) . ' ...';
        }

        return $nome;
    }

    /**
     * O nome para uma listagem.
     *
     * @return string
     */
    public function nomeExibicao(): string
    {
        return $this->exibeCampo('nome');
    }

    /**
     * @inheritDoc
     */
    public static function camposCriptografados(): array
    {
        return ['nome'];
    }
}
