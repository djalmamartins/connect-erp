<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\MeterReadingApp;
use Source\Services\Erp\MeterReadings;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\Inspections\InspectionError;
use Source\Services\Inspections\PhotoStorage;

/**
 * App Leituras (ADR 0695): prédio pela localização, relógios do mês com média e avisos, leitura com foto (corrige sem
 * duplicar e troca a foto), foto inválida não deixa leitura, ponto do prédio só quando falta e escopo por condomínio.
 */
final class MeterReadingAppIntegrationTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private User $admin;
    private MeterReadingApp $app;
    private string $root;
    private int $water;
    private int $gas;
    private int $betaMeter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alpha = $this->condominium('Residencial Alfa');
        $this->beta = $this->condominium('Residencial Beta');
        $this->admin = $this->user([$this->alpha, $this->beta]);
        $this->root = sys_get_temp_dir() . '/meter-photos-' . bin2hex(random_bytes(4));
        $this->app = new MeterReadingApp($this->pdo, null, new PhotoStorage($this->root));
        $registry = new RegistryService($this->pdo);
        $u101 = $registry->save($this->admin, 'units', ['condominium_id' => $this->alpha, 'number' => '101', 'type' => 'apartamento'])['id'];
        $this->water = $registry->save($this->admin, 'meters', ['condominium_id' => $this->alpha, 'unit_id' => $u101, 'kind' => 'agua', 'number' => 'H-101', 'initial_reading' => '100'])['id'];
        $this->gas = $registry->save($this->admin, 'meters', ['condominium_id' => $this->alpha, 'unit_id' => $u101, 'kind' => 'gas', 'number' => 'G-101', 'initial_reading' => '5'])['id'];
        $b1 = $registry->save($this->admin, 'units', ['condominium_id' => $this->beta, 'number' => '1', 'type' => 'apartamento'])['id'];
        $this->betaMeter = $registry->save($this->admin, 'meters', ['condominium_id' => $this->beta, 'unit_id' => $b1, 'kind' => 'agua', 'number' => 'B-1', 'initial_reading' => '0'])['id'];
        // Ponto do Alfa (o mesmo da vistoria); o Beta ainda não tem.
        $this->pdo->prepare('INSERT INTO condominium_geolocations (condominium_id, latitude, longitude, radius_m) VALUES (?, -23.5505200, -46.6333080, 150)')->execute([$this->alpha]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/*/*/*.jpg') ?: [] as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function testBuildingsByLocationAndProgress(): void
    {
        $list = $this->app->buildings($this->admin, '-23.5507', '-46.6334', '2026-11');
        self::assertSame(['Residencial Alfa', 'Residencial Beta'], array_column($list, 'name'));
        self::assertTrue($list[0]['here']);
        self::assertLessThan(50, $list[0]['distance_m']);
        self::assertSame(['agua' => ['total' => 1, 'done' => 0], 'gas' => ['total' => 1, 'done' => 0]], $list[0]['kinds']);
        self::assertFalse($list[1]['has_point']);
        self::assertNull($list[1]['distance_m']);

        $far = $this->app->buildings($this->admin, '-22.9', '-43.2', '2026-11');
        self::assertFalse($far[0]['here'], 'No Rio, longe do Alfa: nada abre sozinho.');
        $none = $this->app->buildings($this->admin, null, null, '2026-11');
        self::assertFalse($none[0]['here']);

        $outsider = $this->user([$this->beta]);
        self::assertSame(['Residencial Beta'], array_column($this->app->buildings($outsider, null, null), 'name'));
    }

    public function testBuildingWithoutMeterStillListedLast(): void
    {
        // ADR 0783: antes o prédio sem relógio sumia e o app dizia que não achou o prédio.
        $gamma = $this->condominium('Residencial Gama');
        $user = $this->user([$this->alpha, $this->beta, $gamma]);
        $this->pdo->prepare('INSERT INTO condominium_geolocations (condominium_id, latitude, longitude, radius_m) VALUES (?, -23.5507, -46.6334, 150)')->execute([$gamma]);
        $list = $this->app->buildings($user, '-23.5507', '-46.6334', '2026-11');
        self::assertSame(['Residencial Alfa', 'Residencial Beta', 'Residencial Gama'], array_column($list, 'name'));
        self::assertSame([2, 1, 0], array_column($list, 'meters'));
        self::assertTrue($list[2]['here'], 'Está no prédio: o app abre e avisa que falta cadastrar o relógio.');
        self::assertSame([], $list[2]['kinds']);
        self::assertSame([], $this->app->route($user, $gamma, '2026-11')['meters']);
    }

    public function testRecordWithPhotoCorrectsAndShowsInTheRoute(): void
    {
        $readings = new MeterReadings($this->pdo);
        foreach (['2026-08' => '110', '2026-09' => '120', '2026-10' => '130'] as $competence => $value) {
            $readings->record($this->admin, ['meter_id' => $this->water, 'competence' => $competence, 'reading' => $value, 'read_on' => $competence . '-28']);
        }
        $route = $this->app->route($this->admin, $this->alpha, '2026-11');
        $water = $this->meter($route, $this->water);
        self::assertSame([130.0, '2026-10-28', 10.0, null], [$water['previous_reading'], $water['previous_read_on'], $water['average'], $water['reading']]);
        self::assertSame(['agua' => ['total' => 1, 'done' => 0], 'gas' => ['total' => 1, 'done' => 0]], $route['kinds']);
        self::assertFalse($route['closed']);

        $saved = $this->app->record($this->admin, ['meter_id' => $this->water, 'competence' => '2026-11', 'reading' => '170,5', 'read_on' => '2026-11-20',
            'ocr_reading' => '170,5', 'notes' => 'Vazamento na pia', 'latitude' => '-23.5506', 'longitude' => '-46.6333'], $this->upload());
        self::assertSame([40.5, 'app', true], [$saved['consumption'], $saved['source'], $saved['has_photo']]);
        $row = $this->pdo->query('SELECT * FROM erp_meter_readings WHERE id = ' . (int)$saved['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['app', '170.500', 'Vazamento na pia', '-23.5506000'], [$row['source'], $row['ocr_reading'], $row['notes'], $row['latitude']]);
        $first = (string)$row['photo_path'];
        self::assertFileExists($this->root . '/' . $first);
        self::assertStringStartsWith($this->alpha . '/' . $this->water . '/', $first);

        $water = $this->meter($this->app->route($this->admin, $this->alpha, '2026-11'), $this->water);
        self::assertSame(['spike'], $water['issues'], '40,5 contra a média de 10: a Conferência aponta.');
        self::assertTrue($water['reading']['has_photo']);

        // Mandar de novo (fila sem internet repetindo) corrige a mesma leitura e troca a foto.
        $again = $this->app->record($this->admin, ['meter_id' => $this->water, 'competence' => '2026-11', 'reading' => '140', 'read_on' => '2026-11-20'], $this->upload());
        self::assertSame($saved['id'], $again['id']);
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_meter_readings WHERE competence = \'2026-11\'')->fetchColumn());
        $second = (string)$this->pdo->query('SELECT photo_path FROM erp_meter_readings WHERE id = ' . (int)$saved['id'])->fetchColumn();
        self::assertNotSame($first, $second);
        self::assertFileDoesNotExist($this->root . '/' . $first, 'A foto antiga sai do disco.');
        self::assertSame([], $this->meter($this->app->route($this->admin, $this->alpha, '2026-11'), $this->water)['issues']);

        $file = $this->app->photoFile($this->admin, (int)$saved['id']);
        self::assertSame('image/jpeg', $file['mime']);
        self::assertSame(hash_file('sha256', $file['path']), $file['sha256']);
        $listed = $readings->list($this->admin, $this->alpha, ['competence' => '2026-11'])['data'][0];
        self::assertSame(['app', true], [$listed['source'], $listed['has_photo']], 'A tela Leituras do ERP vê a origem e a foto.');

        $outsider = $this->user([$this->beta]);
        $this->expectException(RegistryNotFound::class);
        $this->app->photoFile($outsider, (int)$saved['id']);
    }

    public function testInvalidPhotoLeavesNoReadingAndRulesOfTheErpStillApply(): void
    {
        $text = tempnam(sys_get_temp_dir(), 'txt');
        file_put_contents($text, 'não é foto');
        try {
            $this->app->record($this->admin, ['meter_id' => $this->gas, 'competence' => '2026-11', 'reading' => '9', 'read_on' => '2026-11-20'],
                ['tmp_name' => $text, 'error' => UPLOAD_ERR_OK, 'size' => filesize($text)]);
            self::fail('Arquivo que não é foto aceito.');
        } catch (InspectionError $error) {
            self::assertSame(422, $error->status);
        } finally {
            @unlink($text);
        }
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_meter_readings')->fetchColumn());

        // Leitura menor que a anterior: recusada, e a foto gravada antes é apagada.
        try {
            $this->app->record($this->admin, ['meter_id' => $this->gas, 'competence' => '2026-11', 'reading' => '4', 'read_on' => '2026-11-20'], $this->upload());
            self::fail('Leitura menor que a anterior aceita.');
        } catch (\InvalidArgumentException) {
        }
        self::assertSame([], glob($this->root . '/*/*/*.jpg') ?: []);

        // Sem foto também vale (digitada à mão).
        $saved = $this->app->record($this->admin, ['meter_id' => $this->gas, 'competence' => '2026-11', 'reading' => '9', 'read_on' => '2026-11-20']);
        self::assertSame([4.0, false], [$saved['consumption'], $saved['has_photo']]);

        $this->pdo->prepare("INSERT INTO erp_month_closings (condominium_id, competence, status) VALUES (?, '2026-12', 'closed')")->execute([$this->alpha]);
        self::assertTrue($this->app->route($this->admin, $this->alpha, '2026-12')['closed']);
        $this->expectException(DomainException::class);
        $this->app->record($this->admin, ['meter_id' => $this->gas, 'competence' => '2026-12', 'reading' => '10', 'read_on' => '2026-11-28']);
    }

    public function testBuildingPointOnlyWhenMissingAndScope(): void
    {
        self::assertTrue($this->app->markLocation($this->admin, $this->beta, ['latitude' => '-23.6', 'longitude' => '-46.7']));
        self::assertFalse($this->app->markLocation($this->admin, $this->beta, ['latitude' => '-10', 'longitude' => '-40']), 'Já tem ponto: não muda por aqui.');
        self::assertFalse($this->app->markLocation($this->admin, $this->alpha, ['latitude' => '-10', 'longitude' => '-40']), 'O ponto da vistoria fica.');
        self::assertSame('-23.6000000', (string)$this->pdo->query('SELECT latitude FROM condominium_geolocations WHERE condominium_id = ' . $this->beta)->fetchColumn());

        $outsider = $this->user([$this->beta]);
        foreach ([
            fn () => $this->app->route($outsider, $this->alpha),
            fn () => $this->app->record($outsider, ['meter_id' => $this->water, 'competence' => '2026-11', 'reading' => '200']),
            fn () => $this->app->markLocation($outsider, $this->alpha, ['latitude' => '-1', 'longitude' => '-1']),
        ] as $call) {
            try {
                $call();
                self::fail('Fora do escopo aceito.');
            } catch (RegistryNotFound) {
                self::assertTrue(true);
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        $this->app->markLocation($this->admin, $this->beta, ['latitude' => '999', 'longitude' => '0']);
    }

    /** @return array{tmp_name:string, error:int, size:int} */
    private function upload(): array
    {
        $file = tempnam(sys_get_temp_dir(), 'jpg');
        $image = imagecreatetruecolor(320, 120);
        imagefill($image, 0, 0, (int)imagecolorallocate($image, 30, 30, 30));
        imagejpeg($image, $file, 80);
        return ['tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => (int)filesize($file)];
    }

    private function meter(array $route, int $id): array
    {
        foreach ($route['meters'] as $meter) {
            if ($meter['meter_id'] === $id) {
                return $meter;
            }
        }
        self::fail('Relógio fora da rota: ' . $id);
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare('INSERT INTO condominiums (name, status, street, number, city) VALUES (?, ?, ?, ?, ?)')->execute([$name, 'active', 'Rua das Palmeiras', '120', 'São Paulo']);
        return (int)$this->pdo->lastInsertId();
    }

    /** @param list<int> $condominiums */
    private function user(array $condominiums): User
    {
        $id = $this->createUser(['level' => 2]);
        $scope = new CondominiumScope($this->pdo);
        foreach ($condominiums as $condominium) {
            $scope->grant($id, $condominium);
        }
        return (new User())->findById($id);
    }
}
