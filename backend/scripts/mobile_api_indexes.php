<?php
declare(strict_types=1);

// Retired utility: never load website configuration or implicitly apply schema.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
fwrite(STDERR, "Use backend/bin/provision-mongodb.php --env=local --uri=mongodb://mongodb:27017 --database=skinsyntax --dry-run. Apply requires an exact confirmation.\n");
exit(2);
