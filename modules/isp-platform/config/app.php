<?php
return [
 'name'=>env('APP_NAME','RemitOva Kenya'),'env'=>env('APP_ENV','production'),'debug'=>(bool)env('APP_DEBUG',false),'url'=>env('APP_URL','http://localhost'),'timezone'=>env('APP_TIMEZONE','UTC'),'locale'=>'en','fallback_locale'=>'en','faker_locale'=>'en_KE','key'=>env('APP_KEY'),'cipher'=>'AES-256-CBC',
 'maintenance'=>['driver'=>'file','store'=>'database'],
 'previous_keys'=>array_filter(explode(',',env('APP_PREVIOUS_KEYS',''))),
 'providers'=>Illuminate\Support\ServiceProvider::defaultProviders()->merge([App\Providers\AppServiceProvider::class])->toArray(),
];
