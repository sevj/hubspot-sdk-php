<?php

/*
 * Hand-made corrections applied on top of HubSpot's specs. Keys never contain a concrete version
 * ("{version}" placeholder), so they keep working across the biannual releases.
 */
return [
    // Spec group => PHP namespace / accessor
    'groups' => [
        'CRM' => 'Crm',
        'CMS' => 'Cms',
    ],

    // Spec slug => API name (namespace, class prefix, accessor)
    'apis' => [
        'crm-crm-owners' => 'Owners',
        'crm-price-book-items-crm-reads-api' => 'PriceBookItems',
        'crm-price-books-crm-reads-api' => 'PriceBooks',
        'crm-public-app-feature-flags-v3' => 'PublicAppFeatureFlags',
        'marketing-campaigns-public-api' => 'Campaigns',
    ],

    // Specs merged into one generic API bound to an object type.
    'families' => [
        'crm-objects' => [
            'prefix' => '/crm/objects/{version}/',
            'name' => 'Objects',
            'canonical' => 'crm-contacts',
            // second path segments that are part of the standard object API
            'literalOps' => ['batch', 'search', 'merge', 'gdpr-delete'],
        ],
    ],

    // Schema name => corrections where the spec does not match what HubSpot accepts or returns.
    'schemas' => [
        // Creating an object without associations is allowed.
        'SimplePublicObjectInputForCreate' => ['optional' => ['associations']],
    ],

    // "METHOD /path/{version}/..." => method name
    'operations' => [
        'PUT /crm/objects/{version}/{objectType}/{objectId}/associations/{toObjectType}/{toObjectId}' => 'associate',
        'PUT /crm/objects/{version}/{objectType}/{objectId}/associations/default/{toObjectType}/{toObjectId}' => 'associateDefault',
        'DELETE /crm/objects/{version}/{objectType}/{objectId}/associations/{toObjectType}/{toObjectId}' => 'dissociate',
        'GET /crm/objects/{version}/{objectType}/{objectId}/associations/{toObjectType}' => 'listAssociations',
        'GET /crm/associations/{version}/definitions/configurations/all' => 'listAllDefinitionConfigurations',
        'GET /crm/associations/{version}/definitions/configurations/{fromObjectType}/{toObjectType}' => 'listDefinitionConfigurations',
        'POST /crm/associations/{version}/definitions/configurations/{fromObjectType}/{toObjectType}/batch/create' => 'batchCreateDefinitionConfigurations',
        'POST /crm/associations/{version}/definitions/configurations/{fromObjectType}/{toObjectType}/batch/purge' => 'batchPurgeDefinitionConfigurations',
        'POST /crm/associations/{version}/definitions/configurations/{fromObjectType}/{toObjectType}/batch/update' => 'batchUpdateDefinitionConfigurations',
        'POST /crm/associations/{version}/usage/high-usage-report/{userId}' => 'createHighUsageReport',
        'POST /crm/associations/{version}/{fromObjectType}/{toObjectType}/batch/associate/default' => 'batchAssociateDefault',
    ],
];
