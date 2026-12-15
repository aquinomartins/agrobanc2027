<?php
declare(strict_types=1);

namespace Agrobanc\Aplicacao;

use Agrobanc\Acesso\Autorizacao;
use Agrobanc\Feira\Catalogo;
use Agrobanc\Nucleo\{Decisao, Motor, Tipo};
use DateTimeImmutable;
use DomainException;
use PDO;
use Throwable;

// Fronteira interna para guardar o cálculo. Sem rota pública ou permissão de escrita na conta web.
final readonly class RegistrarCalculo
{
    public function __construct(private PDO $db, private Motor $motor) {}

    public function aplicar(Autorizacao $acesso, string $ator, string $intencao, string $oferta, int $demanda,
        Decisao $d): string
    {
        $acesso->exigir($ator, 'Registrar cálculo', $oferta);
        $c = $d->contexto;
        if ($c->simulacao || $c->ator !== $ator || $c->tipo !== Tipo::Preco || $c->recurso !== $oferta
            || $c->acao !== 'Calcular preço' || !$d->permitida || !preg_match('/^[a-f0-9]{32}$/D', $intencao)) {
            throw new DomainException('Finalidade ou vínculo inválido.');
        }
        $chave = hash('sha256', json_encode([$ator, $intencao], JSON_THROW_ON_ERROR));
        $this->db->beginTransaction();
        try {
            $linha = (new Catalogo($this->db))->bloquear($oferta);
            $fatos = Catalogo::fatos($linha, $demanda);
            $agora = new DateTimeImmutable();
            $atual = $this->motor->pedir(Tipo::Preco, $ator, $oferta, $linha['revisao'], $agora, $fatos);
            if (!$atual->permitida || !$atual->valores['disponivel'] || $c->instante > $agora || $d->validade <= $agora
                || $c->revisao !== $linha['revisao'] || $c->politica !== $atual->contexto->politica) {
                throw new DomainException('Revisão, política, validade ou disponibilidade mudou.');
            }
            $memoria = $this->motor->memoria($d, $fatos);
            $q = $this->db->prepare('SELECT HEX(decisao) FROM agb_registro_calculo WHERE intencao=UNHEX(?) FOR UPDATE');
            $q->execute([$chave]);
            $anterior = $q->fetchColumn();
            if ($anterior === false) {
                $q = $this->db->prepare('INSERT INTO agb_registro_calculo VALUES (UNHEX(?), UNHEX(?), ?, UTC_TIMESTAMP(6))');
                $q->execute([$chave, $d->id, $memoria]);
            } elseif (strtolower($anterior) !== $d->id) {
                throw new DomainException('Intenção já utilizada com outros termos.');
            }
            $this->db->commit();
            return $d->id;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
