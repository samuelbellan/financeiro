package br.samu.financas;

import android.content.Context;
import android.content.SharedPreferences;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.util.Arrays;
import java.util.HashSet;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.Set;

/**
 * Guarda no celular a configuração do leitor e a fila de avisos ainda não enviados ao PC.
 * Nada daqui sai do aparelho, exceto os itens da fila (que já passaram pelo filtro de app e de "R$").
 */
final class Armazem {
    private static final String PREFS = "notificacoes_banco";
    private static final int FILA_MAX = 300;

    /** Apps de banco conhecidos (pacote -> nome). Outros aparecem sozinhos quando mandam um aviso com "R$". */
    static final Map<String, String> BANCOS = new LinkedHashMap<>();
    static {
        BANCOS.put("com.nu.production", "Nubank");
        BANCOS.put("com.itau", "Itaú");
        BANCOS.put("br.com.bb.android", "Banco do Brasil");
        BANCOS.put("com.bradesco", "Bradesco");
        BANCOS.put("br.com.gabba.Caixa", "Caixa");
        BANCOS.put("com.santander.app", "Santander");
        BANCOS.put("br.com.intermedium", "Inter");
        BANCOS.put("com.c6bank.app", "C6 Bank");
        BANCOS.put("com.picpay", "PicPay");
        BANCOS.put("com.mercadopago.wallet", "Mercado Pago");
    }

    private Armazem() {}

    private static SharedPreferences p(Context c) {
        return c.getApplicationContext().getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }

    static String endpoint(Context c) { return p(c).getString("endpoint", null); }
    static String token(Context c) { return p(c).getString("token", null); }

    static void configurar(Context c, String endpoint, String token) {
        p(c).edit().putString("endpoint", endpoint).putString("token", token).remove("ultimo_erro").apply();
    }

    static boolean temAppsEscolhidos(Context c) { return p(c).contains("apps"); }

    static Set<String> apps(Context c) {
        Set<String> salvo = p(c).getStringSet("apps", null);
        return salvo == null ? new HashSet<>() : new HashSet<>(salvo);
    }

    static void definirApps(Context c, Set<String> pacotes) {
        p(c).edit().putStringSet("apps", new HashSet<>(pacotes)).apply();
    }

    static String ultimoErro(Context c) { return p(c).getString("ultimo_erro", null); }

    static void erro(Context c, String msg) {
        SharedPreferences.Editor e = p(c).edit();
        if (msg == null) e.remove("ultimo_erro"); else e.putString("ultimo_erro", msg);
        e.apply();
    }

    /** Apps que mandaram aviso com "R$" (pacote -> {nome, quando}), para o usuário poder escolher. */
    static synchronized JSONObject vistos(Context c) {
        try { return new JSONObject(p(c).getString("vistos", "{}")); } catch (JSONException e) { return new JSONObject(); }
    }

    static synchronized void marcarVisto(Context c, String pacote, String nome, long quando) {
        JSONObject v = vistos(c);
        try {
            v.put(pacote, new JSONObject().put("nome", nome).put("quando", quando));
        } catch (JSONException ignored) { }
        p(c).edit().putString("vistos", v.toString()).apply();
    }

    static synchronized JSONArray fila(Context c) {
        try { return new JSONArray(p(c).getString("fila", "[]")); } catch (JSONException e) { return new JSONArray(); }
    }

    static synchronized void enfileirar(Context c, JSONObject item) {
        JSONArray f = fila(c);
        f.put(item);
        while (f.length() > FILA_MAX) f.remove(0);
        p(c).edit().putString("fila", f.toString()).apply();
    }

    /** Tira da fila os primeiros n itens (os que o servidor confirmou). */
    static synchronized void removerPrimeiros(Context c, int n) {
        JSONArray f = fila(c);
        JSONArray resto = new JSONArray();
        for (int i = n; i < f.length(); i++) resto.put(f.opt(i));
        p(c).edit().putString("fila", resto.toString()).apply();
    }

    static Set<String> pacotesConhecidos(Context c) {
        Set<String> todos = new HashSet<>(BANCOS.keySet());
        todos.addAll(apps(c));
        JSONObject v = vistos(c);
        for (java.util.Iterator<String> it = v.keys(); it.hasNext(); ) todos.add(it.next());
        return todos;
    }

    static Set<String> conjunto(String... itens) { return new HashSet<>(Arrays.asList(itens)); }
}
