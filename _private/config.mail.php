<?php
if (!defined('APP_RUNNING')) { http_response_code(403); exit('Forbidden'); }

return [
  'host'        => 'smtp.hostinger.com',
  'username'    => 'venkatesh_prasad@anakalitha.org',   // root-domain mailbox
  'password'    => 'Test@2025SLNP',
  'encryption'  => 'ssl',  // ssl=465 (you already verified this)
  'port'        => 465,

  'from_email'  => 'venkatesh_prasad@anakalitha.org',
  'from_name'   => 'Bharath Seva Sangh',
  'to'          => ['sampatthubss@gmail.com','iklatha@gmail.com'],    // default recipients
];
