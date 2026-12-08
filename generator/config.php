<?php

// Specs generated per version. Remove a version's entry (or use no --config) to generate everything.
$crmObjects = [
    'crm-calls', 'crm-carts', 'crm-commerce-payments', 'crm-commerce-subscriptions', 'crm-communications', 'crm-companies',
    'crm-contacts', 'crm-contracts', 'crm-courses', 'crm-deals', 'crm-discounts', 'crm-emails', 'crm-feedback-submissions',
    'crm-fees', 'crm-goal-targets', 'crm-invoices', 'crm-leads', 'crm-line-items', 'crm-listings', 'crm-meetings',
    'crm-notes', 'crm-orders', 'crm-partner-clients', 'crm-partner-services', 'crm-postal-mail', 'crm-products',
    'crm-projects', 'crm-quotes', 'crm-services', 'crm-tasks', 'crm-taxes', 'crm-tickets', 'crm-users',
];

return [
    'specs' => [
        // POC scope: CRM objects + associations, properties, owners, pipelines.
        '2026-09' => [...$crmObjects, 'crm-associations', 'crm-properties', 'crm-crm-owners', 'crm-pipelines'],
    ],
];
