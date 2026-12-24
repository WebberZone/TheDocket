<?php

namespace App\Http\Controllers;

use App\Services\Ai\Providers;
use App\Services\Connections\Connection;
use App\Services\Connections\ConnectionException;
use App\Services\Connections\Field;
use App\Services\Connections\Registry;
use App\Services\Mail\MailProviders;
use App\Services\Sync\Destinations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Connect and disconnect an outside service of any kind, from the fields its
 * module declares. Secrets are posted under "secret", which is never flashed
 * back after an error.
 *
 * @since 0.23.0
 */
class ConnectionController extends Controller
{
    /**
     * @var array<string, class-string<Registry<covariant Connection>>>
     */
    private const KINDS = ['ai' => Providers::class, 'highlights' => Destinations::class, 'mail' => MailProviders::class];

    /**
     * Back to a card, once the password has been confirmed.
     *
     * @since 0.23.0
     */
    public function unlock(string $kind, string $connection): RedirectResponse
    {
        $registry = app(self::KINDS[$kind]);
        $service = $registry->find($connection);
        abort_if($service === null, 404);

        return $this->back($registry, $service);
    }

    /**
     * @since 0.23.0
     */
    public function update(Request $request, string $connection): RedirectResponse
    {
        [$registry, $service] = $this->resolve($request, $connection);
        $values = $labels = $rules = [];

        foreach ($service->fields() as $field) {
            $input = $request->input(($field->secret ? 'secret.' : 'connection.').$field->name);
            // A blank secret keeps the stored one.
            $value = $field->secret && blank($input) ? $service->value($field->name) : $input;
            $values[$field->name] = is_int($value) ? (string) $value : $value;
            $labels[$field->name] = mb_strtolower($field->label);
            $rules[$field->name] = $this->rules($field);
        }

        $validator = Validator::make($values, $rules, [], $labels);

        if ($validator->fails()) {
            return $this->back($registry, $service)->withErrors($validator, 'connection-'.$service->id())->withInput($request->except('secret'));
        }

        try {
            $service->save($service->check($values));
        } catch (ConnectionException $e) {
            return $this->back($registry, $service)->withErrors([$e->field ?? 'connection' => $e->getMessage()], 'connection-'.$service->id())->withInput($request->except('secret'));
        }

        return $this->back($registry, $service)->with('status', $service->name().' is connected.');
    }

    /**
     * @since 0.23.0
     */
    public function destroy(Request $request, string $connection): RedirectResponse
    {
        [$registry, $service] = $this->resolve($request, $connection);
        try {
            $service->disconnect();
        } catch (ConnectionException $e) {
            return $this->back($registry, $service)->withErrors(['connection' => $e->getMessage()], 'connection-'.$service->id());
        }

        return $this->back($registry, $service)->with('status', $service->name().' is disconnected.');
    }

    /**
     * @return array{0: Registry<covariant Connection>, 1: Connection}
     */
    private function resolve(Request $request, string $id): array
    {
        $registry = app(self::KINDS[(string) $request->route('kind')]);
        $service = $registry->find($id);
        abort_if($service === null, 404);

        return [$registry, $service];
    }

    /**
     * @param  Registry<covariant Connection>  $registry
     */
    private function back(Registry $registry, Connection $service): RedirectResponse
    {
        return redirect()->to(route('settings.show', $registry->section()).'#connection-'.$service->id())->with('connection', $service->id());
    }

    /**
     * @return list<mixed>
     */
    private function rules(Field $field): array
    {
        return [
            $field->required ? 'required' : 'nullable',
            ...($field->type === 'number' ? ['integer'] : ['string', 'max:2048']),
            ...($field->options === [] ? [] : [Rule::in(array_keys($field->options))]),
            ...$field->rules,
        ];
    }
}
