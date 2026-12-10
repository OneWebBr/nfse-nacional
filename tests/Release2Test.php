<?php

namespace Hadder\NfseNacional\Tests;

use DOMDocument;
use DOMXPath;
use Hadder\NfseNacional\Dps;
use Hadder\NfseNacional\LeiauteDps;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

class Release2Test extends TestCase
{
    private const SCHEMAS = [
        '1.01' => 'nt009-release2-20261124/DPS_v1.01.xsd',
        '1.02' => 'v1.02-20261208/DPS_v1.02.xsd',
    ];

    public static function versoes(): array
    {
        return ['1.01' => ['1.01'], '1.02' => ['1.02']];
    }

    private function dados(string $versao = '1.01'): stdClass
    {
        $dados = json_decode(file_get_contents(__DIR__ . '/fixtures/nt009.json'));
        $dados->version = $versao;
        $dados->infDPS->indDest = $dados->infDPS->IBSCBS->indDest;
        $dados->infDPS->dest = $dados->infDPS->IBSCBS->dest;
        unset($dados->infDPS->IBSCBS->indDest, $dados->infDPS->IBSCBS->dest);
        return $dados;
    }

    private function validar(stdClass $dados): DOMXPath
    {
        $dom = new DOMDocument();
        self::assertTrue($dom->loadXML((new Dps($dados, LeiauteDps::NT009_RELEASE2))->render()));
        $versao = $dom->documentElement->getAttribute('versao');
        self::assertArrayHasKey($versao, self::SCHEMAS);
        $anterior = libxml_use_internal_errors(true);
        try {
            $valido = $dom->schemaValidate(__DIR__ . '/../storage/schemes/' . self::SCHEMAS[$versao]);
            self::assertTrue($valido, implode("\n", array_map(fn($e) => trim($e->message), libxml_get_errors())));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
        $x = new DOMXPath($dom);
        $x->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');
        return $x;
    }

    #[DataProvider('versoes')]
    public function test_destinatario_na_raiz_segue_a_ordem_do_novo_schema(string $versao): void
    {
        $x = $this->validar($this->dados($versao));
        self::assertSame('1', $x->evaluate('string(/n:DPS/n:infDPS/n:indDest)'));
        self::assertSame(1, $x->query('/n:DPS/n:infDPS/n:toma/following-sibling::*[1][self::n:indDest]')->length);
        self::assertSame(1, $x->query('/n:DPS/n:infDPS/n:indDest/following-sibling::*[1][self::n:dest]')->length);
        self::assertSame(0, $x->query('//n:IBSCBS/n:indDest | //n:IBSCBS/n:dest')->length);
    }

    #[DataProvider('versoes')]
    public function test_indicador_obrigatorio_tambem_sem_ibs_cbs(string $versao): void
    {
        $dados = $this->dados($versao);
        $dados->infDPS->indDest = 0;
        unset($dados->infDPS->dest, $dados->infDPS->IBSCBS);
        $x = $this->validar($dados);
        self::assertSame('0', $x->evaluate('string(/n:DPS/n:infDPS/n:indDest)'));
        self::assertSame(0, $x->query('//n:IBSCBS')->length);
    }

    public function test_rejeita_destinatario_na_posicao_antiga_sem_descartar_dados(): void
    {
        $dados = $this->dados();
        $dados->infDPS->IBSCBS->indDest = 0;
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('indDest e dest devem estar diretamente em infDPS');
        (new Dps($dados, LeiauteDps::NT009_RELEASE2))->render();
    }

    #[DataProvider('versoes')]
    public function test_comercio_exterior_e_municipio_do_evento_no_novo_schema(string $versao): void
    {
        $dados = $this->dados($versao);
        $dados->infDPS->serv->comExt = (object)[
            'mdPrestacao' => 1, 'vincPrest' => 0, 'tpMoeda' => '840',
            'nFatura' => '1001', 'vFatura' => '100.00',
            'mecAFComexP' => '01', 'mecAFComexT' => '01', 'movTempBens' => 1,
            'nDUIMP' => '123456789012345', 'nDUE' => '12345678901234', 'mdic' => 0,
            'nContCambio' => '1002',
        ];
        $dados->infDPS->serv->atvEvento = (object)[
            'xNome' => 'Evento ficticio', 'dtIni' => '2026-11-24', 'dtFim' => '2026-11-25',
            'cMun' => '4316808', 'idAtvEvt' => 'TESTE-1',
        ];
        $x = $this->validar($dados);
        self::assertSame('100.00', $x->evaluate('string(//n:comExt/n:vFatura)'));
        self::assertSame('123456789012345', $x->evaluate('string(//n:comExt/n:nDUIMP)'));
        self::assertSame('4316808', $x->evaluate('string(//n:atvEvento/n:cMun)'));
    }

    #[DataProvider('versoes')]
    public function test_cnpj_alfanumerico_preserva_identificador_no_schema_novo(string $versao): void
    {
        $dados = $this->dados($versao);
        $dados->infDPS->prest->CNPJ = '12ABC34501DE35';
        $x = $this->validar($dados);
        self::assertStringContainsString('12ABC34501DE35', $x->evaluate('string(/n:DPS/n:infDPS/@Id)'));
    }
}
