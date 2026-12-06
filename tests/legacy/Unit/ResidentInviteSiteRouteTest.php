<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * ADR 0773: o link do convite do e-mail (www.<domínio>/convite, ADR 0767) precisa de rota no host do site,
 * fora do CONF_ACCESS_SITE, além dos hosts do ERP, do app e do Studio.
 */
final class ResidentInviteSiteRouteTest extends TestCase
{
    public function testSiteHostRoutesTheInviteBeforeTheSiteSwitch(): void
    {
        $index = (string)file_get_contents(dirname(__DIR__, 3) . '/index.php');
        $start = strpos($index, "} elseif (studio_host()) {");
        self::assertNotFalse($start);
        $siteBranch = strpos($index, "} else {", $start);
        $siteSwitch = strpos($index, 'if (CONF_ACCESS_SITE || $developerBypass) {', (int)$siteBranch);
        self::assertNotFalse($siteBranch);
        self::assertNotFalse($siteSwitch);
        $block = substr($index, (int)$siteBranch, (int)$siteSwitch - (int)$siteBranch);
        foreach (['$route->get("/convite/{token}", "ResidentInvite:open");', '$route->post("/convite/abrir", "ResidentInvite:claim");',
            '$route->get("/convite", "ResidentInvite:form");', '$route->post("/convite", "ResidentInvite:accept");'] as $route) {
            self::assertStringContainsString($route, $block);
        }
    }
}
