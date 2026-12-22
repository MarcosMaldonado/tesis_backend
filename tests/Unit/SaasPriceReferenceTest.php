<?php
namespace Tests\Unit;
use App\Services\SaasPriceReference;
use Tests\TestCase;

class SaasPriceReferenceTest extends TestCase {
    public function test_agreed_reference_is_exact_and_rounded_to_whole_guaranies():void {
        config(['services.adamspay.sandbox.usd_pyg_rate'=>'6500']);
        foreach(['15.00'=>'97500.00','30.00'=>'195000.00','50.00'=>'325000.00'] as $usd=>$pyg){
            $this->assertSame(['moneda'=>'PYG','monto'=>$pyg,'tasa_usd_pyg'=>'6500','referencial'=>true],SaasPriceReference::forUsd($usd));
        }
        config(['services.adamspay.sandbox.usd_pyg_rate'=>'6500.125']);
        $this->assertSame('97502.00',SaasPriceReference::forUsd('15.00')['monto']);
    }
    public function test_invalid_reference_or_price_never_invents_an_equivalent():void {
        foreach([null,'','0','-6500','6,500','1e3','1000001','6500.12345'] as $rate){
            config(['services.adamspay.sandbox.usd_pyg_rate'=>$rate]);$this->assertNull(SaasPriceReference::forUsd('15.00'));
        }
        config(['services.adamspay.sandbox.usd_pyg_rate'=>'6500']);
        foreach(['0','-15','15e2','abc','999999999999.99'] as $price)$this->assertNull(SaasPriceReference::forUsd($price));
    }
}
