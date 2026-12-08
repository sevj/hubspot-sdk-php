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
        'commerce-paymentsaccounts' => 'PaymentsAccounts',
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

    // Path segments that only group endpoints and are left out of method names.
    'ignoredSegments' => ['multi-language'],

    // Multipart fields HubSpot declares as strings but expects to contain JSON: arrays are accepted and encoded.
    'jsonFormFields' => ['options', 'importRequest', 'config', 'request'],

    // Path parameters that hold a path with slashes (each segment is encoded, "/" kept), by spec slug.
    'slashPathParams' => [
        'cms-source-code' => ['path'],
    ],

    // Schema name => corrections where the spec does not match what HubSpot accepts or returns.
    'schemas' => [
        // Creating an object without associations is allowed.
        'SimplePublicObjectInputForCreate' => ['optional' => ['associations']],
        // The first page of a search has no cursor; limit, properties and sorts have defaults.
        'PublicObjectSearchRequest' => ['optional' => ['after', 'limit', 'properties', 'sorts']],
        // "id" declared required but missing in real responses.
        'UrlMapping' => ['optional' => ['id']],
        'ForecastTypeSettingPublicResponse' => ['optional' => ['id']],
        // Declared as an object, returned as a CSS color string.
        'PublicButtonStyleSettings' => ['mixed' => ['backgroundColor']],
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

        // Files and source code
        'POST /files/{version}/files' => 'upload',
        'POST /cms/source-code/{version}/{environment}/validate/{path}' => 'validateContent',

        // Automation actions: functions by type vs by id
        'GET /automation/actions/{version}/{appId}/{definitionId}/functions/{functionType}' => 'listFunctionsByType',
        'PUT /automation/actions/{version}/{appId}/{definitionId}/functions/{functionType}' => 'createFunction',
        'DELETE /automation/actions/{version}/{appId}/{definitionId}/functions/{functionType}' => 'deleteFunctionByType',

        // Lists: GET /crm/lists fetches several lists by id
        'GET /crm/lists/{version}' => 'getMany',

        // Object library
        'GET /crm/object-library/{version}/enablement' => 'listEnablements',

        // Property validations
        'GET /crm/property-validations/{version}/{objectTypeId}' => 'listForObjectType',
        'GET /crm/property-validations/{version}/{objectTypeId}/{propertyName}' => 'listForProperty',

        // Marketing events: HubSpot internal id vs external (app) ids
        'GET /marketing/marketing-events/{version}/associations/{marketingEventId}/lists' => 'listAssociatedLists',
        'PUT /marketing/marketing-events/{version}/associations/{marketingEventId}/lists/{listId}' => 'associateList',
        'DELETE /marketing/marketing-events/{version}/associations/{marketingEventId}/lists/{listId}' => 'dissociateList',
        'GET /marketing/marketing-events/{version}/associations/{externalAccountId}/{externalEventId}/lists' => 'listAssociatedListsByExternalId',
        'PUT /marketing/marketing-events/{version}/associations/{externalAccountId}/{externalEventId}/lists/{listId}' => 'associateListByExternalId',
        'DELETE /marketing/marketing-events/{version}/associations/{externalAccountId}/{externalEventId}/lists/{listId}' => 'dissociateListByExternalId',
        'POST /marketing/marketing-events/{version}/{objectId}/attendance/{subscriberState}/create' => 'recordAttendance',
        'POST /marketing/marketing-events/{version}/{objectId}/attendance/{subscriberState}/email-create' => 'recordAttendanceByEmail',
        'POST /marketing/marketing-events/{version}/attendance/{externalEventId}/{subscriberState}/create' => 'recordAttendanceByExternalId',
        'POST /marketing/marketing-events/{version}/attendance/{externalEventId}/{subscriberState}/email-create' => 'recordAttendanceByEmailAndExternalId',
        'GET /marketing/marketing-events/{version}/participations/{marketingEventId}' => 'getParticipations',
        'GET /marketing/marketing-events/{version}/participations/{marketingEventId}/breakdown' => 'listParticipationBreakdown',
        'GET /marketing/marketing-events/{version}/participations/{externalAccountId}/{externalEventId}' => 'getParticipationsByExternalId',
        'GET /marketing/marketing-events/{version}/participations/{externalAccountId}/{externalEventId}/breakdown' => 'listParticipationBreakdownByExternalId',
    ],
];
