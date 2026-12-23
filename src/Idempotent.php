<?php

// Generated from openapi.json by `composer generate`. Do not edit.

declare(strict_types=1);

namespace Veldhost;

/** @internal Writes that accept an Idempotency-Key, so they are safe to retry. */
final class Idempotent
{
    public const OPERATIONS = [
        'POST /sites/{slug}/deploy' => true,
        'POST /sites/{slug}/backups' => true,
        'POST /sites/{slug}/restore' => true,
        'POST /sites/{slug}/app-update' => true,
        'POST /sites/{slug}/staging' => true,
        'POST /sites/{slug}/cron' => true,
        'DELETE /sites/{slug}/cron/{index}' => true,
        'PUT /domains/{domain}/nameservers' => true,
        'POST /dns/{zone}/records' => true,
        'PUT /dns/{zone}/records/{record}' => true,
        'DELETE /dns/{zone}/records/{record}' => true,
        'POST /dns/{zone}/import' => true,
        'POST /data/query' => true,
        'POST /dashboards' => true,
        'PUT /dashboards/{uid}' => true,
        'DELETE /dashboards/{uid}' => true,
        'POST /dashboards/{uid}/panels' => true,
        'PUT /dashboards/{uid}/panels/{key}' => true,
        'DELETE /dashboards/{uid}/panels/{key}' => true,
        'POST /jobs' => true,
        'PUT /jobs/{id}' => true,
        'DELETE /jobs/{id}' => true,
        'POST /jobs/{id}/run' => true,
        'POST /jobs/runs/{id}/cancel' => true,
        'POST /pipelines' => true,
        'PUT /pipelines/{id}' => true,
        'DELETE /pipelines/{id}' => true,
        'POST /pipelines/{id}/preview' => true,
        'POST /pipelines/{id}/run' => true,
        'POST /webhooks' => true,
        'DELETE /webhooks/{id}' => true,
        'POST /webhooks/{id}/test' => true,
        'POST /orders' => true,
        'DELETE /orders/{order}' => true,
        'PUT /sites/{slug}/env/{key}' => true,
        'DELETE /sites/{slug}/env/{key}' => true,
        'PATCH /sites/{slug}/runtime' => true,
        'PATCH /sites/{slug}/build' => true,
        'PATCH /sites/{slug}/queue-worker' => true,
        'POST /sites/{slug}/redirects' => true,
        'DELETE /sites/{slug}/redirects' => true,
        'POST /sites/{slug}/domain' => true,
        'POST /sites/{slug}/deploys/{id}/approve' => true,
        'POST /sites/{slug}/deploys/{id}/discard' => true,
        'POST /sites/{slug}/deploys/{id}/rollback' => true,
        'DELETE /mail/mailboxes/{address}/api-keys/{id}' => true,
        'POST /mail/{domain}/verify' => true,
        'POST /domains/{domain}/dnssec' => true,
        'PUT /domains/{domain}/glue' => true,
        'DELETE /domains/{domain}/glue/{host}' => true,
    ];
}
