<?php

namespace DeGecko\NovaMultiFilter;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;

class MultiFilter extends Filter
{
    public $component = 'multi-filter';

    protected array $defaults = [];

    protected array $handlers = [];

    protected bool $log = false;

    public function __construct(string $name, protected array $columns, protected $tap = null)
    {
        $this->name = $name;

        $columns = Arr::mapWithKeys($columns, function ($column, $key) {
            if ($column instanceof Filter) {
                $novaReq = NovaRequest::createFrom(request());

                $this->handlers[$key] = fn($value, $q) => $column->apply($novaReq, $q, $value);

                return [$key => array_flip($column->options($novaReq))];
            }

            return [$key => $column];
        });

        $this->withMeta(['columns' => $columns]);
    }

    public function apply(NovaRequest $request, $query, $value): Builder
    {
        is_callable($this->tap) and $query->tap($this->tap);

        foreach ($value as $column => $colValue) {
            if (! $colSetup = $this->columns[$column] ?? null) {
                continue;
            }

            $column = str($column)->before(' ')->toString();
            $mergeIntoReq = true;

            if ($colSetup instanceof Collection) {
                $colSetup = $colSetup->toArray();
            }

            if (isset($this->handlers[$column])) {
                $query->tap(fn($q) => $this->handlers[$column]($colValue, $q));
            } elseif (is_array($colSetup)) {
                if (data_get($colSetup, 0) === 'bitwise') {
                    $query->whereRaw("$column & ?", [$colValue]);
                } elseif (is_array($colValue) && array_key_exists('from', $colValue)) {
                    $colValue['from'] and $query->whereDate($column, '>=', $colValue['from']);
                    $colValue['to'] and $query->whereDate($column, '<=', $colValue['to']);

                    if (! $colValue['from'] and ! $colValue['to']) {
                        $mergeIntoReq = false;
                    }
                } else {
                    $query->where($column, $colValue);
                }
            } else {
                $likeable = str_replace('#', $colValue, $colSetup);

                if ($colSetup === '%w%') {
                    $colValue = trim(preg_replace('/[^a-z0-9]+/', '%', $colValue), '%');
                    $likeable = "%$colValue%";
                }

                $query->where($column, 'like', $likeable);
            }

            if ($mergeIntoReq) {
                $request->merge([
                    str_replace('.', '_', "multiFilter.$column") => $colValue,
                ]);
            }
        }

        $this->log and logger($query->toRawSql());

        return $query;
    }

    public function defaults(array $defaults): self
    {
        $this->defaults = $defaults;

        return $this;
    }

    public function getFilters(): array
    {
        return $this->columns;
    }

    public function handlers(array $handlers): self
    {
        $this->handlers = $handlers;

        return $this;
    }

    public function log(): self
    {
        $this->log = true;

        return $this;
    }

    public function options(NovaRequest $request): array
    {
        return [];
    }

    public function jsonSerialize(): array
    {
        return [
            ...parent::jsonSerialize(),
            'currentValue' => $this->defaults,
        ];
    }
}