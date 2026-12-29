<?php
/**
 * Database settings - the only place you need to edit.
 *
 *   XAMPP (default): host localhost, port 3306, user root, password empty
 *   MAMP:            port 8889, password root
 *
 * Environment variables (DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME) win over
 * these values; the optional Docker setup uses them (see docker-compose.yml).
 */

return [
    'host'     => getenv('DB_HOST') ?: 'localhost',
    'port'     => (int) (getenv('DB_PORT') ?: 3306),
    'user'     => getenv('DB_USER') ?: 'root',
    'password' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    'database' => getenv('DB_NAME') ?: 'learnflow_db',
    'socket'   => getenv('DB_SOCKET') ?: null,
];
