<?php

namespace App\Features\Deployment\Services;

use Illuminate\Database\Connection;
use RuntimeException;

final class MigrationTarget
{
    public function fingerprint(Connection $connection, string $expectedUser): string
    {
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('Expected a MySQL connection.');
        }

        $server = $connection->selectOne(
            'SELECT @@server_uuid AS uuid, DATABASE() AS db, CURRENT_USER() AS account',
            [], false
        );
        $tls = $connection->selectOne("SHOW SESSION STATUS LIKE 'Ssl_cipher'", [], false);

        if (empty($tls->Value) || empty($server->uuid) || $server->db !== 'dancepro'
            || ! str_starts_with($server->account, $expectedUser.'@')) {
            throw new RuntimeException('Unexpected migration account, schema, server or TLS status.');
        }

        return hash('sha256', $server->uuid.'/'.$server->db);
    }
}
