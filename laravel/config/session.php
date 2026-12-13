<?php
return ['driver'=>'file','lifetime'=>60,'expire_on_close'=>true,'encrypt'=>true,'files'=>storage_path('framework/sessions'),'connection'=>null,'table'=>'bp_sessions','store'=>null,'lottery'=>[2,100],'cookie'=>'pebisnis_business_session','path'=>'/','domain'=>null,'secure'=>true,'http_only'=>true,'same_site'=>'lax','partitioned'=>false];
