<?php

namespace App\Services\Paiement\Prestataires;

use RuntimeException;

/** Pas de réponse exploitable (délai dépassé, panne) : l'issue est INCONNUE, ce n'est pas un échec. */
class PrestataireInjoignable extends RuntimeException {}
