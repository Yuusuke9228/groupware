<?php
use PHPUnit\Framework\TestCase;
use Services\ReportSeal;

final class ReportSealTest extends TestCase
{
    public function testConfiguredCertificateAndInvalidPassword(): void
    {
        require_once __DIR__.'/../../vendor/autoload.php';
        $previous=[getenv('TEAMSPACE_PDF_P12'),getenv('TEAMSPACE_PDF_PASSWORD')];
        $file=tempnam(sys_get_temp_dir(),'studio-test-');
        $password=bin2hex(random_bytes(24));
        try {
            $key=openssl_pkey_new(['private_key_bits'=>2048]);
            $csr=openssl_csr_new(['commonName'=>'Temporary fixture'],$key);
            $cert=openssl_csr_sign($csr,null,$key,1);
            self::assertTrue(openssl_pkcs12_export_to_file($cert,$file,$key,$password));
            putenv('TEAMSPACE_PDF_P12='.$file);
            putenv('TEAMSPACE_PDF_PASSWORD='.$password);
            $pdf=new TCPDF();
            ReportSeal::sign($pdf);
            $pdf->AddPage();
            $bytes=$pdf->Output('test.pdf','S');
            self::assertStringContainsString('/ByteRange',$bytes);
            putenv('TEAMSPACE_PDF_PASSWORD=wrong');
            $this->expectException(RuntimeException::class);
            ReportSeal::sign(new TCPDF());
        }finally{
            unlink($file);
            foreach(['TEAMSPACE_PDF_P12','TEAMSPACE_PDF_PASSWORD'] as $i=>$name){
                putenv($name.($previous[$i]===false?'':'='.$previous[$i]));
            }
        }
    }

    public function testInvalidBackgroundIsNotAccepted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ReportSeal::backgrounds([base64_encode('not an image')]);
    }
}
