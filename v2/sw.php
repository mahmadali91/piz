<?php
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
readfile(__DIR__ . '/sw.js');
