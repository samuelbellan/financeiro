package br.samu.financas;

import android.content.Context;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.Future;

/**
 * Manda a fila para o PC em lotes de até 5. Se o PC estiver fora, a fila fica guardada
 * e vai na próxima notificação, ao abrir o app ou ao tocar em "Enviar agora".
 */
final class Enviador {
    private static final ExecutorService FILA = Executors.newSingleThreadExecutor();
    // Lotes pequenos: o servidor interpreta cada aviso com o Gemini antes de responder.
    private static final int LOTE = 5;

    private Enviador() {}

    static Future<Integer> enviar(Context ctx) {
        final Context c = ctx.getApplicationContext();
        return FILA.submit(() -> enviarAgora(c));
    }

    /** Roda na thread do executor. Devolve quantos itens o servidor aceitou. */
    private static int enviarAgora(Context c) {
        String endpoint = Armazem.endpoint(c);
        String token = Armazem.token(c);
        if (endpoint == null || token == null) return 0;

        int total = 0;
        while (true) {
            JSONArray fila = Armazem.fila(c);
            if (fila.length() == 0) break;

            int n = Math.min(LOTE, fila.length());
            JSONArray lote = new JSONArray();
            for (int i = 0; i < n; i++) lote.put(fila.opt(i));

            int status = post(endpoint, token, lote);
            if (status == 200) {
                Armazem.removerPrimeiros(c, n);
                Armazem.erro(c, null);
                total += n;
            } else if (status == 422) {
                // Lote recusado pela validação: descarta para não travar a fila para sempre.
                Armazem.removerPrimeiros(c, n);
                Armazem.erro(c, "Servidor recusou " + n + " aviso(s).");
            } else {
                Armazem.erro(c, status == 401 ? "Token recusado: conecte o celular de novo."
                    : status < 0 ? "PC fora do ar; os avisos esperam no celular." : "Servidor respondeu " + status + ".");
                break;
            }
        }
        return total;
    }

    private static int post(String endpoint, String token, JSONArray itens) {
        HttpURLConnection con = null;
        try {
            byte[] corpo = new JSONObject().put("itens", itens).toString().getBytes(StandardCharsets.UTF_8);
            con = (HttpURLConnection) new URL(endpoint).openConnection();
            con.setRequestMethod("POST");
            con.setConnectTimeout(10000);
            con.setReadTimeout(60000); // a interpretação no servidor pode levar alguns segundos por aviso
            con.setDoOutput(true);
            con.setRequestProperty("Content-Type", "application/json");
            con.setRequestProperty("Accept", "application/json");
            con.setRequestProperty("Authorization", "Bearer " + token);
            try (OutputStream os = con.getOutputStream()) { os.write(corpo); }
            return con.getResponseCode();
        } catch (Exception e) {
            return -1;
        } finally {
            if (con != null) con.disconnect();
        }
    }
}
