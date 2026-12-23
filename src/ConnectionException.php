<?php

declare(strict_types=1);

namespace Veldhost;

/** No answer arrived: DNS, TLS, a dropped connection or a request timeout. */
final class ConnectionException extends VeldhostException {}
