<?php

namespace IVR\MultiTenancyUtils\Exceptions;

use RuntimeException;

/**
 * crm-api answered that the network does not exist: a valid answer, not a failure.
 */
class CrmApiNotFoundException extends RuntimeException {}
