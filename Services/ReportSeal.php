<?php
namespace Services;

final class ReportSeal
{
    public static function sign(\TCPDF $pdf,bool $demo=false): void
    {
        $bundle=getenv('TEAMSPACE_PDF_P12');
        $password=getenv('TEAMSPACE_PDF_PASSWORD')?:'';
        if($demo){
            $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
            $csr=openssl_csr_new(['organizationName'=>'TeamSpace Demo','countryName'=>'JP','stateOrProvinceName'=>'Ishikawa','commonName'=>'TeamSpace DEMO - not identity verified'],$key,['digest_alg'=>'sha256']);
            $cert=openssl_csr_sign($csr,null,$key,1,['digest_alg'=>'sha256'],random_int(1,2147483647));
            if(!$cert||!openssl_x509_export($cert,$pem)||!openssl_pkey_export($key,$secret))throw new \RuntimeException('Demo signing unavailable');
        }else{
            $path=$bundle?realpath($bundle):false;
            if(!$path||!is_file($path)||str_starts_with($path,realpath(__DIR__.'/..').DIRECTORY_SEPARATOR)||
                (fileperms($path)&0007)||!openssl_pkcs12_read(file_get_contents($path),$data,$password))throw new \RuntimeException('Signature configuration missing');
            $pem=$data['cert'];$secret=$data['pkey'];
        }
        $meta=openssl_x509_parse($pem);
        if(!$meta||time()<$meta['validFrom_time_t']||time()>=$meta['validTo_time_t']||!openssl_x509_check_private_key($pem,$secret))throw new \RuntimeException('Certificate invalid');
        $pdf->setSignature($pem,$secret,'','',2,['Name'=>$meta['subject']['CN']??'TeamSpace','Reason'=>$demo?'DEMO ONLY':'TeamSpace report']);
    }

    public static function backgrounds(array $input): array
    {
        if(!array_is_list($input)||count($input)>10)throw new \InvalidArgumentException();
        $bytes=0;
        foreach($input as $i=>$page){
            if(!is_string($page)||($bytes+=strlen($page))>2400000)throw new \InvalidArgumentException();
            $jpeg=base64_decode($page,true);
            $size=$jpeg?@getimagesizefromstring($jpeg):false;
            if(!$size||$size[2]!==IMAGETYPE_JPEG||$size[0]*$size[1]>4500000)throw new \InvalidArgumentException();
            $image=@imagecreatefromstring($jpeg);
            if(!$image)throw new \InvalidArgumentException();
            ob_start();
            try {imagejpeg($image,null,92);$input[$i]=base64_encode(ob_get_contents());}
            finally {ob_end_clean();}
        }
        if(strlen(json_encode($input))>3000000)throw new \InvalidArgumentException();
        return $input;
    }

    public static function page(\TCPDF $pdf,array $images,int $page,float $w,float $h): void
    {
        if(!$images)return;
        $data=base64_decode($images[count($images)===1?0:$page-1]??'',true);
        $size=$data?getimagesizefromstring($data):false;
        if(!$size||abs($size[0]/$size[1]-$w/$h)>0.01)throw new \InvalidArgumentException('Background mismatch');
        $pdf->Image('@'.$data,0,0,$w,$h,'JPEG');
        $pdf->SetXY(10,10);
    }
}
