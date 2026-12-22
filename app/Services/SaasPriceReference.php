<?php
namespace App\Services;

class SaasPriceReference {
    public static function rate():?string {
        $rate=config('services.adamspay.sandbox.usd_pyg_rate');
        return is_string($rate) && preg_match('/^\d{1,7}(\.\d{1,4})?$/D',$rate)
            && bccomp($rate,'0',4)>0 && bccomp($rate,'1000000',4)<=0 ? $rate : null;
    }
    public static function forUsd(string $usd):?array {
        $rate=self::rate();
        if(!$rate || !preg_match('/^\d{1,12}(\.\d{1,2})?$/D',$usd) || bccomp($usd,'0',2)<=0)return null;
        // One rounding rule for both the displayed reference and the confirmed checkout.
        $amount=bcadd(bcmul($usd,$rate,4),'0.5',0).'.00';
        if(bccomp($amount,'999999999999.99',2)>0)return null;
        return ['moneda'=>'PYG','monto'=>$amount,'tasa_usd_pyg'=>$rate,'referencial'=>true];
    }
}
