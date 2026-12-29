<?php
use PHPUnit\Framework\TestCase;

final class ProductionLibrariesTest extends TestCase
{
    public function testJapanesePdfAndMailGeneration(): void
    {
        $pdf=new TCPDF();
        $pdf->AddPage();
        $pdf->SetFont('unifont','',12);
        $pdf->Cell(0,10,'売上明細書');
        self::assertStringStartsWith('%PDF-', $pdf->Output('', 'S'));

        $mail=new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->CharSet='UTF-8';
        $mail->setFrom('sender@example.invalid');
        $mail->addAddress('user@example.invalid');
        $mail->Subject='申請通知';
        $mail->Body='動作確認';
        self::assertTrue($mail->preSend());
        self::assertStringContainsString('user@example.invalid',$mail->getSentMIMEMessage());
    }

    public function testAuthAndPushAutoload(): void
    {
        foreach ([Jumbojett\OpenIDConnectClient::class, OneLogin\Saml2\Auth::class,
            RobRichards\XMLSecLibs\XMLSecurityDSig::class, Minishlink\WebPush\WebPush::class] as $class) {
            self::assertTrue(class_exists($class),$class);
        }
    }
}
