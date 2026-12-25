<?php

namespace App\Services\Paiement\Prestataires;

use RuntimeException;

/** Refus certain du prestataire : l'opération n'a pas eu lieu. */
class PrestataireRefus extends RuntimeException {}
