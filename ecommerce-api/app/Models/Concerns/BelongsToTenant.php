<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::creating(function ($model): void {
            if (! empty($model->tenant_id)) {
                return;
            }

            if (! app()->bound('currentTenant')) {
                return;
            }

            $model->tenant_id = app('currentTenant')->id;
        });

        static::addGlobalScope('tenant', function (Builder $builder): void {
            if (! app()->bound('currentTenant')) {
                return;
            }

            $builder->where($builder->getModel()->getTable().'.tenant_id', app('currentTenant')->id);
        });
    }
}