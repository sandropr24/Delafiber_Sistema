<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Anulacion extends BaseConfig
{
    public bool $requiereRevisorDistinto = false;

    public function __construct()
    {
        parent::__construct();
        $envVal = env('anulacion.requiereRevisorDistinto');
        if ($envVal !== null) {
            $this->requiereRevisorDistinto = filter_var($envVal, FILTER_VALIDATE_BOOLEAN);
        }
    }
}
