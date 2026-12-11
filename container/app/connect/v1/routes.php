<?php

declare(strict_types=1);

/**
 * Aplicativo do morador (ADR 0302) — rotas. Incluído por index.php a partir de
 * moves_container_path('residents', CONF_VIEW_APP). No host do app (app.connect.lab) as rotas ficam
 * na raiz e também em /app (links antigos e o retorno do 2FA); nos demais hosts, só em /app.
 * Os dados vêm de Source\Services\Resident (os mesmos da API /api/v1/resident).
 */

$route->namespace("Source\\Controllers\\App\\Resident");
foreach (app_host() ? ['', '/app'] : ['/app'] as $appBase) {
    $route->group($appBase);
    $route->get("/", "AppScreens:home");
    $route->get("/login", "AppLogin:login");
    $route->post("/login", "AppLogin:login");
    $route->get("/recuperar-senha", "AppLogin:forgot");
    $route->post("/sair", "AppLogin:logout");
    $route->post("/unidade", "AppScreens:chooseUnit");
    $route->get("/seguranca", "AppScreens:security");
    $route->post("/seguranca", "AppScreens:updateSecurity");
    $route->get("/seguranca/codigos", "AppScreens:recoveryCodes");
    $route->get("/manifest.webmanifest", "AppScreens:manifest");
    $route->get("/sw.js", "AppScreens:serviceWorker");
    $route->get("/offline", "AppScreens:offline");
    $route->get("/descadastrar/{token}", "AppUnsubscribe:show");
    $route->post("/descadastrar/{token}", "AppUnsubscribe:show");
    // Assinar a ata ou o edital pelo link (ADR 0828): sem login, CSRF no envio.
    $route->get("/assinar/{token}", "AppSignature:show");
    $route->post("/assinar/{token}", "AppSignature:show");
    $route->get("/assinar/{token}/pdf", "AppSignature:pdf");

    $route->get("/boletos", "AppScreens:charges");
    $route->get("/boletos/{id}/pdf", "AppScreens:chargePdf");
    $route->get("/boletos/{id}/recibo", "AppScreens:receipt");
    $route->get("/boletos/{id}", "AppScreens:charge");
    $route->get("/prestacao-de-contas", "AppScreens:accountability");
    $route->get("/comunicados", "AppScreens:announcements");
    $route->get("/comunicados/{id}/pdf", "AppScreens:announcementPdf");
    $route->get("/comunicados/{id}/anexos/{attachment}", "AppScreens:announcementFile");
    $route->get("/reservas", "AppScreens:reservations");
    $route->get("/reservas/area/{id}", "AppScreens:reservationArea");
    $route->post("/reservas", "AppScreens:reserve");
    $route->post("/reservas/lista-de-espera", "AppScreens:waitlist");
    $route->post("/reservas/{id}/cancelar", "AppScreens:cancelReservation");
    $route->get("/ocorrencias", "AppScreens:occurrences");
    $route->post("/ocorrencias", "AppScreens:reportOccurrence");
    $route->get("/ocorrencias/{id}", "AppScreens:ticket");
    $route->post("/ocorrencias/{id}/mensagens", "AppScreens:replyTicket");
    $route->get("/encomendas", "AppScreens:deliveries");
    $route->get("/visitantes", "AppScreens:visits");
    $route->post("/visitantes", "AppScreens:authorizeVisit");
    $route->post("/visitantes/{id}/cancelar", "AppScreens:cancelVisit");
    $route->get("/assembleias", "AppScreens:assemblies");
    $route->get("/assembleias/{id}/edital", "AppScreens:notice");
    $route->get("/assembleias/{id}", "AppScreens:assembly");
    $route->get("/documentos", "AppScreens:documents");
    $route->get("/documentos/{id}", "AppScreens:documentFile");
    $route->get("/minha-unidade", "AppScreens:unit");
    $route->post("/minha-unidade/veiculos", "AppScreens:addVehicle");
    $route->post("/minha-unidade/veiculos/{id}/remover", "AppScreens:removeVehicle");
    $route->post("/minha-unidade/pets", "AppScreens:addPet");
    $route->post("/minha-unidade/pets/{id}/remover", "AppScreens:removePet");
    $route->get("/cnd", "AppScreens:certificates");
    $route->post("/cnd", "AppScreens:issueCertificate");
    $route->get("/cnd/{id}", "AppScreens:certificatePdf");
    $route->get("/minha-unidade/moradores", "AppScreens:household");
    $route->post("/minha-unidade/moradores", "AppScreens:addHousehold");
    $route->post("/minha-unidade/moradores/{id}/bloquear", "AppScreens:blockHousehold");
    $route->get("/resolva-facil", "AppScreens:resolve");
    $route->get("/perfil", "AppScreens:profile");
    $route->get("/perfil/foto", "AppScreens:photo");
    $route->post("/perfil/foto", "AppScreens:uploadPhoto");
    $route->post("/perfil/foto/remover", "AppScreens:deletePhoto");
    $route->get("/boas-vindas", "AppScreens:welcome");
    // LGPD (ADR 0604): aceite dos termos, novidades e pedidos do titular.
    $route->get("/termos", "AppScreens:terms");
    $route->post("/termos", "AppScreens:acceptTerms");
    $route->get("/privacidade", "AppScreens:privacy");
    $route->post("/privacidade/novidades", "AppScreens:privacyMarketing");
    $route->post("/privacidade/pedido", "AppScreens:privacyRequest");
    $route->post("/boas-vindas", "AppScreens:finishWelcome");
    $route->get("/avisos", "AppScreens:notifications");
    $route->get("/buscar", "AppScreens:search");
    $route->get("/ops/{errcode}", "AppScreens:error");
}
unset($appBase);
$route->namespace(null);
$route->group(null);
