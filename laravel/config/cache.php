<?php
return ['default'=>'file','stores'=>['file'=>['driver'=>'file','path'=>(getenv('BP_PILOT_APP')==='1'?'/pilot-private/cache':storage_path('framework/cache/data')),'lock_path'=>storage_path('framework/cache/data')]],'prefix'=>'pebisnis_business_'];
