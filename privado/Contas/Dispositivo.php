<?php
declare(strict_types=1);

namespace Agrobanc\Contas;

trait Dispositivo
{
    private const COOKIE_DISPOSITIVO = '__Host-agrobanc-dispositivo';

    private ?array $cookieDispositivo = null;

    public function enviarCookieDispositivo(): void
    {
        if ($this->cookieDispositivo === null) {
            return;
        }
        [$valor,$expira] = $this->cookieDispositivo;
        setcookie(self::COOKIE_DISPOSITIVO,$valor,[
            'expires'=>$expira,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax',
        ]);
    }

    private function lembrarDispositivo(string $id): void
    {
        $prova = bin2hex(random_bytes(32));
        $this->sql('UPDATE agb_dispositivo SET lembranca=?,lembrar_ate=UTC_TIMESTAMP()+INTERVAL 90 DAY WHERE id=?',
            [hash('sha256',$prova,true),$id]);
        $this->cookieDispositivo = [$id . '.' . $prova,time()+90*86400];
    }

    private function restaurarDispositivo(): ?array
    {
        $cookie = $_COOKIE[self::COOKIE_DISPOSITIVO] ?? '';
        if (!is_string($cookie) || !preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/D',$cookie,$partes)) {
            return null;
        }
        $id = $partes[1];
        $p = $this->sql('SELECT c.*,(d.lembrar_ate<UTC_TIMESTAMP()+INTERVAL 83 DAY) AS renovar_lembranca
            FROM agb_dispositivo d JOIN agb_conta c ON c.id=d.conta
            WHERE d.id=? AND d.lembranca=? AND d.lembrar_ate>UTC_TIMESTAMP()
            AND d.revogado IS NULL AND c.ativa=1 AND c.geracao=d.geracao FOR UPDATE',[$id,hash('sha256',$partes[2],true)])->fetch();
        if (!$p) {
            $this->cookieDispositivo = ['',time()-3600];
            return null;
        }
        $this->limparSessao();
        $_SESSION += ['dispositivo'=>$id,'conta'=>$p['id'],'espaco'=>'comprador'];
        $this->sql('UPDATE agb_dispositivo SET resumo=?,criado=UTC_TIMESTAMP(),visto=UTC_TIMESTAMP() WHERE id=?',
            [hash('sha256',session_id(),true),$id]);
        if ($p['renovar_lembranca']) {
            $this->sql('UPDATE agb_dispositivo SET lembrar_ate=UTC_TIMESTAMP()+INTERVAL 90 DAY WHERE id=?',[$id]);
            $this->cookieDispositivo = [$cookie,time()+90*86400];
        }
        unset($p['renovar_lembranca']);
        return $p;
    }

    private function atualizarLembranca(string $id): void
    {
        $cookie = $_COOKIE[self::COOKIE_DISPOSITIVO] ?? '';
        if (!is_string($cookie) || !str_starts_with($cookie,$id . '.')) {
            return;
        }
        $prova = substr($cookie,33);
        if (!preg_match('/^[a-f0-9]{64}$/D',$prova)) {
            return;
        }
        $mudou = $this->sql('UPDATE agb_dispositivo SET lembrar_ate=UTC_TIMESTAMP()+INTERVAL 90 DAY
            WHERE id=? AND lembranca=? AND lembrar_ate>UTC_TIMESTAMP() AND lembrar_ate<UTC_TIMESTAMP()+INTERVAL 83 DAY',
            [$id,hash('sha256',$prova,true)])->rowCount();
        if ($mudou) {
            $this->cookieDispositivo = [$cookie,time()+90*86400];
        }
    }
}
