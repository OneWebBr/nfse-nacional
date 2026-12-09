<?php

namespace Hadder\NfseNacional\Tests;

use Hadder\NfseNacional\Tools;
use InvalidArgumentException;
use NFePHP\Common\Certificate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EndpointsVersaoTest extends TestCase
{
    private static ?Certificate $certificado = null;

    private static function certificado(): Certificate
    {
        if (self::$certificado === null) {
            $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $csr = openssl_csr_new(['commonName' => 'TESTE NFSE:00000000000191'], $chave);
            $x509 = openssl_csr_sign($csr, null, $chave, 1);
            openssl_pkcs12_export($x509, $pfx, $chave, 'teste');
            self::$certificado = Certificate::readPfx($pfx, 'teste');
        }
        return self::$certificado;
    }

    private function tools(array $config): Tools
    {
        return new Tools(json_encode($config), self::certificado());
    }

    public static function urlsProvider(): array
    {
        return [
            'producao 1.02 sefin' => [1, '1.02', 1, 'https://sefin.nfse.gov.br/v2'],
            'producao 1.02 adn' => [1, '1.02', 2, 'https://adn.nfse.gov.br/v2'],
            'producao 1.02 emissor' => [1, '1.02', 3, 'https://www.nfse.gov.br/EmissorNacional'],
            'homologacao 1.02 sefin' => [2, '1.02', 1, 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional'],
            'homologacao 1.02 adn' => [2, '1.02', 2, 'https://adn.producaorestrita.nfse.gov.br'],
            'producao 1.03 sefin' => [1, '1.03', 1, 'https://sefin.nfse.gov.br/v2'],
            'producao 1.10 adn' => [1, '1.10', 2, 'https://adn.nfse.gov.br/v2'],
            'producao 2.00 sefin' => [1, '2.00', 1, 'https://sefin.nfse.gov.br/v2'],
            'producao 1.00 sefin' => [1, '1.00', 1, 'https://sefin.nfse.gov.br/sefinnacional'],
            'producao versao invalida sefin' => [1, 'v2', 1, 'https://sefin.nfse.gov.br/sefinnacional'],
            'producao sem versao sefin' => [1, null, 1, 'https://sefin.nfse.gov.br/sefinnacional'],
            'producao sem versao adn' => [1, null, 2, 'https://adn.nfse.gov.br'],
            'producao versao vazia sefin' => [1, '', 1, 'https://sefin.nfse.gov.br/sefinnacional'],
            'producao 1.01 sefin' => [1, '1.01', 1, 'https://sefin.nfse.gov.br/sefinnacional'],
            'producao 1.01 adn' => [1, '1.01', 2, 'https://adn.nfse.gov.br'],
            'homologacao 1.01 sefin' => [2, '1.01', 1, 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional'],
            'homologacao sem versao adn' => [2, null, 2, 'https://adn.producaorestrita.nfse.gov.br'],
        ];
    }

    #[DataProvider('urlsProvider')]
    public function testUrlPorAmbienteEVersao(int $tpamb, ?string $versao, int $origem, string $esperada): void
    {
        $config = ['tpamb' => $tpamb];
        if ($versao !== null) {
            $config['versao'] = $versao;
        }
        $this->assertSame($esperada, $this->tools($config)->getApiUrl($origem));
    }

    public function testVersaoNumericaNoJsonTambemUsaV2(): void
    {
        $tools = new Tools('{"tpamb":1,"versao":1.02}', self::certificado());
        $this->assertSame('https://sefin.nfse.gov.br/v2', $tools->getApiUrl(1));
    }

    public function testEnderecoV2DeHomologacaoConfiguravel(): void
    {
        $tools = $this->tools([
            'tpamb' => 2,
            'versao' => '1.02',
            'urls' => ['sefin_v2_homologacao' => 'https://sefin.producaorestrita.nfse.gov.br/v2'],
        ]);
        $this->assertSame('https://sefin.producaorestrita.nfse.gov.br/v2', $tools->getApiUrl(1));
        $this->assertSame('https://adn.producaorestrita.nfse.gov.br', $tools->getApiUrl(2));
    }

    public function testPrefeituraComEnderecoProprioMantemEnderecoNaVersaoV2(): void
    {
        $tools = $this->tools(['tpamb' => 1, 'versao' => '1.02', 'prefeitura' => '3501608']);
        $this->assertSame('https://nfse.americana.sp.gov.br/api/adn/dps/recepcao', $tools->getApiUrl(1));
        $this->assertSame('https://adn.nfse.gov.br/v2', $tools->getApiUrl(2));
    }

    public function testConsultaEventosSemTipoNaVersaoV2LancaErro(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('exige tipoEvento e nSequencial');
        $this->tools(['tpamb' => 1, 'versao' => '1.02'])->consultarNfseEventos('chave');
    }

    public function testConsultaEventosSemSequencialNaVersaoV2LancaErro(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->tools(['tpamb' => 1, 'versao' => '1.02'])->consultarNfseEventos('chave', '101101');
    }

    public function testOrigemDesconhecidaLancaErro(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->tools(['tpamb' => 1])->getApiUrl(9);
    }
}
