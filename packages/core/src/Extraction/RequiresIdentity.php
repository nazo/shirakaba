<?php

declare(strict_types=1);

namespace Shirakaba\Core\Extraction;

/** An extractor that refuses anonymous requests for a non-nullable parameter. */
interface RequiresIdentity extends ParameterExtractor {}
