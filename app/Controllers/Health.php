<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class Health extends BaseController
{
    public function index(): ResponseInterface
    {
        $database = null;
        try {
            $database = db_connect(null, false);
            $row = $database->query('SELECT 1 AS ready')->getRowArray();

            if ((int) ($row['ready'] ?? 0) !== 1) {
                throw new \RuntimeException('Database not ready.');
            }

            return $this->response->setHeader('Cache-Control', 'no-store')
                ->setJSON(['status' => 'ok'])->setStatusCode(200);
        } catch (Throwable) {
            return $this->response->setHeader('Cache-Control', 'no-store')
                ->setJSON(['status' => 'unavailable'])->setStatusCode(503);
        } finally {
            $database?->close();
        }
    }
}
