<?php

it('uses only a recorded vehicle make as the product brand', function () {
    $source = file_get_contents(resource_path('views/vehicle-details.blade.php'));

    expect($source)
        ->toContain("\$schemaBrandName = trim((string) (\$vehicleGroup->make->name ?? ''));")
        ->toContain("if (\$schemaBrandName !== '')")
        ->toContain("'name' => \$schemaBrandName")
        ->toContain("'@type' => \$schemaPriceIsValid ? 'Product' : 'Service'")
        ->toContain("\$vehicleSchema['offers'] = [")
        ->not->toContain("'name' => \$vehicleGroup->make->name ?? config('app.name')");
});
