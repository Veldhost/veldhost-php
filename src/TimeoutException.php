<?php

declare(strict_types=1);

namespace Veldhost;

/** A wait gave up; the work itself may still finish. */
final class TimeoutException extends VeldhostException {}
