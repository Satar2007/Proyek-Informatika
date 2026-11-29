<?php

return [
    // Opt in per machine; preserve the original low-memory profile by default.
    // Owner V20 keeps its existing 8192 context and all other options.
    'local_context' => in_array(env('JIMNY_AI_LOCAL_CONTEXT', 2048), [8192, '8192'], true) ? 8192 : 2048,
];
