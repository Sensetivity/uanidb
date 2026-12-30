<?php

namespace App\Domain\AnimeImport\Exceptions;

use Exception;

/**
 * MAL rates the anime as hentai, and the import was asked not to accept it.
 */
final class AdultAnimeException extends Exception {}
