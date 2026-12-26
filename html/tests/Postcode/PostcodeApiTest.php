<?php

namespace App\Tests\Postcode;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PostcodeApiTest extends WebTestCase
{
    private const HEADER = 'PLZ;ALORT;ONAME;OZUSATZ;OTL_NAME;BUNDESLAND;REGIERUNGSBEZIRK;KREIS;GEMEINDE;PLZ_ART_AUSLIEFERUNG;PLZ_KGS';

    private const ROWS = [
        '01001;1;Dresden;;;Sachsen;;;;Postfach;14612000',
        '01067;1;Dresden;;Altstadt;Sachsen;;;;Zustellung;14612000',
        '01067;1;Dresden;;Friedrichstadt;Sachsen;;;;Zustellung;14612000',
        '15837;2;Baruth;/Mark;;Brandenburg;;;;Zustellung und Postfach;12072014',
        '60311;3;Frankfurt;am Main;;Hessen;;;;Zustellung;06412000',
        '80331;4;München;;;Bayern;;;;Zustellung;09162000',
        '87491;5;Jungholz;;;;;;;Zustellung;00000110',
        '99998;6;Körner;;;Thüringen;;;;Zustellung;16064037',
        '99998;7;Mühlhausen;/Thüringen;Grabe;Thüringen;;;;Zustellung;16064046',
    ];

    private KernelBrowser $client;
    private string $file;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->file = tempnam(sys_get_temp_dir(), 'plz');
        $this->removeDatabase();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        gc_collect_cycles();
        unlink($this->file);
    }

    #[DataProvider('provideSearches')]
    public function testSearch(string $queryString, array $expected): void
    {
        $this->import(self::ROWS);

        self::assertSame($expected, $this->search($queryString));
    }

    public static function provideSearches(): iterable
    {
        yield 'postcode prefix, delivery only, no duplicates' => ['q=010', ['01067 Dresden']];
        yield 'all kinds' => ['q=010&all=1', ['01001 Dresden', '01067 Dresden']];
        yield 'several cities per postcode' => ['q=99998', ['99998 Körner', '99998 Mühlhausen/Thüringen']];
        yield 'limit' => ['q=99998&limit=1', ['99998 Körner']];
        yield 'umlaut' => ['q=m%C3%BCn', ['80331 München']];
        yield 'umlaut, upper case' => ['q=M%C3%9CN', ['80331 München']];
        yield 'umlaut written as ue' => ['q=Muen', ['80331 München']];
        yield 'name addition' => ['q=frankfurt+am', ['60311 Frankfurt am Main']];
        yield 'addition with slash' => ['q=Baruth/M', ['15837 Baruth/Mark']];
        yield 'postcode and city' => ['q=99998+m', ['99998 Mühlhausen/Thüringen']];
        yield 'too many digits' => ['q=010671', []];
        yield 'wildcard is no wildcard' => ['q=%25', []];
        yield 'empty' => ['q=', []];
        yield 'missing' => ['', []];
    }

    public function testResponseFormat(): void
    {
        $this->import(self::ROWS);

        $this->client->request('GET', '/api/postcodes?q=01067');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame('[{"postcode":"01067","city":"Dresden","state":"Sachsen"}]', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/api/postcodes?q=87491');
        self::assertSame('[{"postcode":"87491","city":"Jungholz","state":null}]', $this->client->getResponse()->getContent());
    }

    #[DataProvider('provideInvalidParameters')]
    public function testInvalidParameters(string $queryString): void
    {
        $this->client->request('GET', '/api/postcodes?'.$queryString);

        self::assertResponseStatusCodeSame(400);
        self::assertArrayHasKey('error', json_decode($this->client->getResponse()->getContent(), true));
    }

    public static function provideInvalidParameters(): iterable
    {
        yield ['q=01&limit=0'];
        yield ['q=01&limit=51'];
        yield ['q=01&limit=abc'];
        yield ['q[]=01'];
        yield ['q=%FC'];
        yield ['q=01&all=vielleicht'];
    }

    public function testWithoutImport(): void
    {
        $this->client->request('GET', '/api/postcodes?q=01');

        self::assertResponseStatusCodeSame(503);
    }

    public function testImportReplacesOldEntries(): void
    {
        $this->import(self::ROWS);
        $this->import([...\array_slice(self::ROWS, 2), '20095;8;Hamburg;;;Hamburg;;;;Zustellung;02000000']);

        self::assertSame([], $this->search('q=01001&all=1'));
        self::assertSame(['20095 Hamburg'], $this->search('q=200'));
    }

    #[DataProvider('provideInvalidFiles')]
    public function testFailedImportKeepsOldData(string $content, string $message): void
    {
        $this->import(self::ROWS);

        file_put_contents($this->file, $content);
        $tester = $this->runImport();

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString($message, $tester->getDisplay());
        self::assertSame(['01067 Dresden'], $this->search('q=010'));
    }

    public static function provideInvalidFiles(): iterable
    {
        $rows = implode("\r\n", self::ROWS)."\r\n";

        yield 'wrong header' => ["PLZ;ORT\r\n".$rows, 'Zeile 1:'];
        yield 'no rows' => [self::HEADER."\r\n", 'keine Daten'];
        yield 'missing columns after valid rows' => [self::HEADER."\r\n".$rows.'20095;8;Ham', 'Zeile 11:'];
        yield 'invalid postcode' => [self::HEADER."\r\n1067;1;Dresden;;;Sachsen;;;;Zustellung;14612000", 'Zeile 2:'];
        yield 'unknown kind' => [self::HEADER."\r\n01067;1;Dresden;;;Sachsen;;;;Drohne;14612000", 'Zeile 2:'];
        yield 'far fewer rows' => [self::HEADER."\r\n".self::ROWS[1], 'erzwingen'];
    }

    public function testForceAllowsFewerRows(): void
    {
        $this->import(self::ROWS);
        $this->import([self::ROWS[1]], ['--force' => true]);

        self::assertSame([], $this->search('q=99998'));
    }

    #[DataProvider('provideInvalidLogins')]
    public function testAdminRequiresLogin(array $server): void
    {
        $this->client->request('GET', '/admin', server: $server);

        self::assertResponseStatusCodeSame(401);
    }

    public static function provideInvalidLogins(): iterable
    {
        yield 'none' => [[]];
        yield 'wrong password' => [['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'wrong']];
        yield 'empty password' => [['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => '']];
    }

    public function testAdminUpload(): void
    {
        $this->writeFile(self::ROWS);
        $this->upload('http://localhost');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.success', '8 Einträge importiert (vorher 0).');
        self::assertSame(['01067 Dresden'], $this->search('q=010'));
    }

    public function testAdminUploadOfInvalidFileKeepsOldData(): void
    {
        $this->import(self::ROWS);
        file_put_contents($this->file, 'kein Export');
        $this->upload('http://localhost');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.error', 'Zeile 1:');
        self::assertSame(['01067 Dresden'], $this->search('q=010'));
    }

    public function testAdminUploadFromOtherSiteIsRejected(): void
    {
        $this->writeFile(self::ROWS);
        $this->upload('http://evil.example');

        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/api/postcodes?q=01');
        self::assertResponseStatusCodeSame(503);
    }

    private function upload(string $origin): void
    {
        $login = ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'test-password'];
        $token = $this->client->request('GET', '/admin', server: $login)->filter('[name=_token]')->attr('value');
        $this->client->request('POST', '/admin', ['_token' => $token], ['file' => new UploadedFile($this->file, 'raw.txt', test: true)], $login + ['HTTP_ORIGIN' => $origin, 'HTTP_REFERER' => $origin.'/']);
    }

    private function writeFile(array $rows): void
    {
        $content = implode("\r\n", [self::HEADER, ...$rows])."\r\n";
        file_put_contents($this->file, mb_convert_encoding($content, 'ISO-8859-1', 'UTF-8'));
    }

    private function import(array $rows, array $options = []): void
    {
        $this->writeFile($rows);
        $this->runImport($options)->assertCommandIsSuccessful();
    }

    private function runImport(array $options = []): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:postcodes:import'));
        $tester->execute(['file' => $this->file] + $options);

        return $tester;
    }

    /**
     * @return list<string>
     */
    private function search(string $queryString): array
    {
        $this->client->request('GET', '/api/postcodes?'.$queryString);
        self::assertResponseIsSuccessful();

        return array_map(
            static fn (array $row) => $row['postcode'].' '.$row['city'],
            json_decode($this->client->getResponse()->getContent(), true),
        );
    }

    private function removeDatabase(): void
    {
        $path = self::getContainer()->getParameter('app.database_path');
        foreach (['', '-wal', '-shm'] as $suffix) {
            if (is_file($path.$suffix)) {
                unlink($path.$suffix);
            }
        }
    }
}
