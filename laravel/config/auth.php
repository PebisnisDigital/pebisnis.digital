<?php
// BusinessAdmin and SandboxBuyer use independent explicit session grants.
// Do not resolve legacy V2 admin records via Laravel's default guard.
return [
 'defaults'=>['guard'=>'web','passwords'=>'users'],
 'guards'=>['web'=>['driver'=>'session','provider'=>'users']],
 'providers'=>['users'=>['driver'=>'database','table'=>'bp_auth_disabled']],
 'password_timeout'=>10800,
];
