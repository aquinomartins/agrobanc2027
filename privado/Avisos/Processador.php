<?php
declare(strict_types=1);

namespace Agrobanc\Avisos;

use Agrobanc\Feira\Catalogo;
use LogicException;
use PDO;
use PDOException;
use PDOStatement;

require_once __DIR__ . '/../Feira/Catalogo.php';

final readonly class Processador
{
    public function __construct(private PDO $db) {}

    private function sql(string $consulta, array $parametros = []): PDOStatement
    {
        $q = $this->db->prepare($consulta);
        $q->execute($parametros);
        return $q;
    }

    private function gravar(string $origem, string $escopo, string $destino, string $tipo, string $recurso, array $oferta = []): bool
    {
        $id = hash('sha256', implode('|', [$origem,$escopo,$destino]));
        try {
            $this->sql('INSERT INTO agb_aviso (id,escopo,destino,tipo,recurso,banca_oferta,alerta,expira)
                VALUES (UNHEX(?),?,?,?,UNHEX(?),UNHEX(?),UNHEX(?),FROM_UNIXTIME(?))',
                [$id,$escopo,$destino,$tipo,$recurso,$oferta['banca'] ?? null,$oferta['alerta'] ?? null,$oferta['expira'] ?? null]);
            return true;
        } catch (PDOException $erro) {
            if (($erro->errorInfo[1] ?? 0) !== 1062) {
                throw $erro;
            }
            return false;
        }
    }

    private function avisarPedido(array $evento): void
    {
        $tipo = $evento['tipo'];
        $recurso = $evento['intencao'];
        if (preg_match('/^(caso|fim)_([A-Fa-f0-9]{32})$/D', $tipo, $partes)) {
            $tipo = $partes[1] === 'caso' ? 'caso_aberto' : 'caso_resolvido';
            $recurso = $partes[2];
        }
        $this->gravar($evento['id'],'conta',$evento['comprador'],$tipo,$recurso);
        $this->gravar($evento['id'],'banca',$evento['banca'],$tipo,$recurso);
    }

    private function eventos(): array
    {
        $eventos = $this->sql('SELECT HEX(e.id) AS id,e.tipo,(e.criado>=UTC_TIMESTAMP()-INTERVAL 7 DAY) AS recente,
            p.comprador,HEX(p.banca) AS banca,HEX(p.intencao) AS intencao
            FROM agb_evento_pedido e JOIN agb_pedido p ON p.id=e.pedido
            WHERE e.processado IS NULL AND (e.adiamento IS NULL OR e.adiamento<=UTC_TIMESTAMP(6))
            ORDER BY e.criado,e.id LIMIT 24 FOR UPDATE OF e')->fetchAll();
        $tratados = $falhas = 0;
        foreach ($eventos as $evento) {
            $this->sql('SAVEPOINT aviso_pedido');
            try {
                if ($evento['recente']) {
                    $this->avisarPedido($evento);
                }
                $this->sql('UPDATE agb_evento_pedido SET processado=UTC_TIMESTAMP(6),adiamento=NULL WHERE id=UNHEX(?)', [$evento['id']]);
                $tratados++;
            } catch (PDOException $erro) {
                if (in_array($erro->errorInfo[1] ?? 0,[1205,1213],true)) {
                    throw $erro;
                }
                $this->sql('ROLLBACK TO SAVEPOINT aviso_pedido');
                // Conserva o evento e deixa outros pedidos avançarem. Atraso máximo de uma hora.
                $this->sql('UPDATE agb_evento_pedido
                    SET adiamento=UTC_TIMESTAMP(6)+INTERVAL LEAST(60,15*(tentativas+1)) MINUTE,
                        tentativas=LEAST(255,tentativas+1) WHERE id=UNHEX(?)', [$evento['id']]);
                $falhas++;
            }
            $this->sql('RELEASE SAVEPOINT aviso_pedido');
        }
        return compact('tratados','falhas');
    }

    private function alertas(): int
    {
        $pendentes = $this->sql("SELECT HEX(a.id) AS id,a.conta,HEX(a.produto) AS produto,HEX(a.regiao) AS regiao,a.tipo,a.teto
            FROM agb_alerta a JOIN agb_conta c ON c.id=a.conta AND c.ativa=1
            WHERE a.estado='ativo' AND (a.verificada IS NULL OR a.verificada<=UTC_TIMESTAMP(6)-INTERVAL 15 MINUTE)
            ORDER BY a.verificada,a.id LIMIT 12 FOR UPDATE OF a")->fetchAll();
        $catalogo = new Catalogo($this->db);
        $novos = 0;
        foreach ($pendentes as $a) {
            $oferta = $catalogo->paraAlerta($a['produto'],$a['regiao'],$a['teto']);
            if ($oferta) {
                $origem = 'alerta|' . $a['id'] . '|' . $oferta['id'] . '|' . $oferta['revisao'];
                $novos += (int)$this->gravar($origem,'conta',$a['conta'],'alerta_'.$a['tipo'],$oferta['id'],
                    ['banca'=>$oferta['banca'],'alerta'=>$a['id'],'expira'=>min($oferta['limite'],$oferta['retirada'],time()+86400)]);
            }
            $this->sql('UPDATE agb_alerta SET verificada=UTC_TIMESTAMP(6) WHERE id=UNHEX(?)', [$a['id']]);
        }
        return $novos;
    }

    public function processar(): array
    {
        if (!$this->db->inTransaction()) {
            throw new LogicException('O processamento requer uma transação.');
        }
        $inicio = hrtime(true);
        if (!$this->sql('SELECT id FROM agb_rotina_aviso WHERE id=1 FOR UPDATE SKIP LOCKED')->fetchColumn()) {
            return ['ocupado'=>true,'tratados'=>0,'falhas'=>0,'alertas'=>0];
        }
        $lote = $this->eventos();
        $lote['alertas'] = $this->alertas();
        $duracao = intdiv(hrtime(true)-$inicio,1000000);
        $this->sql('UPDATE agb_rotina_aviso SET ultima=UTC_TIMESTAMP(6),duracao_ms=?,tratados=?,falhas=?,alertas=? WHERE id=1',
            [$duracao,$lote['tratados'],$lote['falhas'],$lote['alertas']]);
        return $lote + ['ocupado'=>false];
    }
}
