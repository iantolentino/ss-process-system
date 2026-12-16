<?php
// Live updates: open pages ask for this number every 15 seconds (app.js) and reload when it has changed.
define('PASSIVE', true);
require_login();
session_write_close();   // never make the person's next click wait for this request
header('Content-Type: text/plain');
header('Cache-Control: no-store');
echo content_stamp();
