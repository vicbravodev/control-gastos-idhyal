<?php

namespace App\Services\Sat;

use RuntimeException;

/**
 * El SAT no respondió o respondió algo que no se pudo leer. No invalida la factura:
 * se vuelve a consultar más tarde.
 */
final class SatServiceUnavailableException extends RuntimeException {}
