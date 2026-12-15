<?php

return [
    'defaults' => ['guard' => 'api'],
    'guards' => [
        'api' => ['driver' => 'fixture-token'],
    ],
];
