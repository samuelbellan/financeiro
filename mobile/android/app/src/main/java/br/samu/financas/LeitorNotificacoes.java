package br.samu.financas;

import android.app.Notification;
import android.content.pm.ApplicationInfo;
import android.content.pm.PackageManager;
import android.os.Bundle;
import android.service.notification.NotificationListenerService;
import android.service.notification.StatusBarNotification;

import org.json.JSONException;
import org.json.JSONObject;

import java.util.regex.Pattern;

/**
 * Serviço que o Android chama a cada notificação. Só guarda as dos apps escolhidos que tenham "R$"
 * e manda para o PC; o resto é ignorado sem sair do celular.
 */
public class LeitorNotificacoes extends NotificationListenerService {
    private static final Pattern VALOR = Pattern.compile("R\\$\\s*-?\\d");

    @Override
    public void onListenerConnected() {
        Enviador.enviar(this);
    }

    @Override
    public void onNotificationPosted(StatusBarNotification sbn) {
        try {
            processar(sbn);
        } catch (Exception ignored) {
            // Nunca derrubar o serviço por causa de uma notificação estranha.
        }
    }

    private void processar(StatusBarNotification sbn) throws JSONException {
        String pacote = sbn.getPackageName();
        if (pacote == null || pacote.equals(getPackageName())) return;

        Notification n = sbn.getNotification();
        if (n == null || (n.flags & Notification.FLAG_GROUP_SUMMARY) != 0 || sbn.isOngoing()) return;

        Bundle ex = n.extras;
        String titulo = texto(ex.getCharSequence(Notification.EXTRA_TITLE));
        String corpo = texto(ex.getCharSequence(Notification.EXTRA_BIG_TEXT));
        if (corpo.isEmpty()) corpo = texto(ex.getCharSequence(Notification.EXTRA_TEXT));
        if (corpo.isEmpty()) {
            CharSequence[] linhas = ex.getCharSequenceArray(Notification.EXTRA_TEXT_LINES);
            if (linhas != null) {
                StringBuilder sb = new StringBuilder();
                for (CharSequence l : linhas) sb.append(l).append('\n');
                corpo = sb.toString().trim();
            }
        }
        if (corpo.isEmpty() || !VALOR.matcher(titulo + " " + corpo).find()) return;

        String nome = nomeDoApp(pacote);
        Armazem.marcarVisto(this, pacote, nome, sbn.getPostTime());

        if (!Armazem.apps(this).contains(pacote)) return;

        JSONObject item = new JSONObject()
            .put("pacote", pacote)
            .put("app", nome)
            .put("titulo", titulo)
            .put("texto", corpo)
            .put("postada_em", sbn.getPostTime());
        Armazem.enfileirar(this, item);
        Enviador.enviar(this);
    }

    private String nomeDoApp(String pacote) {
        String conhecido = Armazem.BANCOS.get(pacote);
        if (conhecido != null) return conhecido;
        try {
            PackageManager pm = getPackageManager();
            ApplicationInfo info = pm.getApplicationInfo(pacote, 0);
            return pm.getApplicationLabel(info).toString();
        } catch (PackageManager.NameNotFoundException e) {
            return pacote;
        }
    }

    private static String texto(CharSequence cs) {
        return cs == null ? "" : cs.toString().trim();
    }
}
