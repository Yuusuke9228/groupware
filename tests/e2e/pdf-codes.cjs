// Rasterize the actual first PDF page at 254 dpi (10 pixels/mm).
const {execFileSync}=require('node:child_process');
const {MultiFormatReader,BinaryBitmap,HybridBinarizer,RGBLuminanceSource,DecodeHintType,BarcodeFormat}=require('@zxing/library');
const assert=require('node:assert/strict');
assert.ok(process.argv.length>2,'Specify a free-report PDF');
for(const file of process.argv.slice(2)){
    for(const [format,x,y,w,h] of [['QR_CODE',161,12,33,33],['CODE_128',110,43,81,19]]){
        const pgm=execFileSync('pdftoppm',['-singlefile','-gray','-r','254','-x',x*10,'-y',y*10,'-W',w*10,'-H',h*10,file].map(String));
        const header='P5\n'+w*10+' '+h*10+'\n255\n';
        assert.equal(pgm.subarray(0,header.length).toString(),header);
        const image=new RGBLuminanceSource(Uint8ClampedArray.from(pgm.subarray(header.length)),w*10,h*10);
        const decoded=new MultiFormatReader().decode(new BinaryBitmap(new HybridBinarizer(image)),
            new Map([[DecodeHintType.POSSIBLE_FORMATS,[BarcodeFormat[format]]]]));
        assert.equal(decoded.getText(),'TS-001');
        console.log(file,format,'OK');
    }
}
