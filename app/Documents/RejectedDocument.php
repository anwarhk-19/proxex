<?php

namespace App\Documents;

use RuntimeException;

/** The upload cannot be accepted. The message is written for the customer and never names the file. */
class RejectedDocument extends RuntimeException {}
