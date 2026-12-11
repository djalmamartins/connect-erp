<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Services\Talk\TalkTokens;

/** Enquetes dos grupos do Talk (ADR 0831): rotas, escopo e OpenAPI ligados. */
final class TalkPollsRoutesTest extends TestCase
{
    private function file(string $path): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testRoutesScopeAndOpenApiAreWired(): void
    {
        $index = $this->file('index.php');
        foreach (['get("/talk/condominiums/{id}/assemblies", "Talk:pollAssemblies"', 'post("/talk/polls", "Talk:pollRegister"', 'post("/talk/polls/{id}/votes", "Talk:pollVotes"'] as $route) {
            self::assertStringContainsString('$route->' . $route . ', null, \\Source\\Support\\Middleware\\TalkApiAuthenticated::class);', $index);
        }
        self::assertArrayHasKey('polls.write', TalkTokens::SCOPES);
        self::assertSame(3, substr_count($this->file('source/Controllers/Api/V1/Talk.php'), "agent('polls.write')"));
        $openapi = $this->file('docs/api/openapi.yaml');
        foreach (['/talk/condominiums/{id}/assemblies:', '/talk/polls:', '/talk/polls/{id}/votes:'] as $needle) {
            self::assertStringContainsString($needle, $openapi);
        }
    }
}
