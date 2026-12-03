<?php
// The standalone SQL form is retired; use the guarded MVC login.
header('Location: ../public/index.php?auth=login', true, 303);
exit;
