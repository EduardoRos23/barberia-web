<?php
header('Content-Type: text/plain');
echo password_hash('admin123', PASSWORD_DEFAULT);