package br.com.agrobanc.feira;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;

public class FeiraActivity extends Activity {
    private static final Uri FEIRA = Uri.parse("https://www.agrobanc.com.br/");

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        abrirFeira();
    }

    private void abrirFeira() {
        Intent feira = new Intent(Intent.ACTION_VIEW, FEIRA);
        feira.addCategory(Intent.CATEGORY_BROWSABLE);
        // O navegador com Custom Tabs reconhece a sessão nula e usa seu perfil habitual.
        Bundle opcoes = new Bundle();
        opcoes.putBinder("android.support.customtabs.extra.SESSION", null);
        opcoes.putInt("android.support.customtabs.extra.TOOLBAR_COLOR", 0xff105943);
        feira.putExtras(opcoes);
        try {
            startActivity(feira);
            finish();
        } catch (ActivityNotFoundException semNavegador) {
            new AlertDialog.Builder(this)
                .setTitle("Abrir a feira")
                .setMessage("Ative um navegador no aparelho para acessar o Agrobanc.")
                .setPositiveButton("Tentar novamente", (dialogo, botao) -> abrirFeira())
                .setNegativeButton("Fechar", (dialogo, botao) -> finish())
                .setOnCancelListener(dialogo -> finish())
                .show();
        }
    }
}
