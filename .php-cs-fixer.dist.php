<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

return (new PhpCsFixer\Config())->setRules([
    '@Symfony' => true,
    'global_namespace_import' => false,
    'no_superfluous_phpdoc_tags' => false,
    'yoda_style' => false,
])
    ->setFinder(PhpCsFixer\Finder::create()->in(__DIR__)->exclude(['vendor', '.phpunit.cache']));
