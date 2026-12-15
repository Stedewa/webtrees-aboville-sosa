<?php

/**
 * Sosa-d'Aboville — webtrees module
 * Sosa-Stradonitz (ancestors) and d'Aboville (descendants) numbering from one or
 * more reference individuals, kinship paths and the “Links & S.-d'A.” kinship web.
 *
 * Copyright (C) 2026 Stedewa — https://github.com/Stedewa/webtrees-aboville-sosa
 *
 * This program is free software: you can redistribute it and/or modify it under the
 * terms of the GNU General Public License as published by the Free Software Foundation,
 * either version 3 of the License, or (at your option) any later version.
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY
 * WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
 * PARTICULAR PURPOSE. See the GNU General Public License for more details.
 */

declare(strict_types=1);

namespace AbovilleSosa;

require_once __DIR__ . '/src/TreeGraph.php';
require_once __DIR__ . '/src/Numbering.php';
require_once __DIR__ . '/src/AbovilleSosaModule.php';

return new AbovilleSosaModule();
