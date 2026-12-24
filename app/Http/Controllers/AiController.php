<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\Ai\AiException;
use App\Services\Ai\AiSettings;
use App\Services\Ai\ArticleAssistant;
use App\Services\Ai\Provider;
use App\Services\Ai\Providers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The AI settings and the actions on an article.
 *
 * @since 0.22.0
 */
class AiController extends Controller
{
    /**
     * Choose the provider and its model. Keys are saved by its card.
     *
     * @since 0.22.0
     */
    public function update(Request $request, AiSettings $settings, Providers $providers): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(array_keys(array_filter($providers->all(), fn (Provider $provider): bool => $provider->connected())))],
            'model' => ['nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9][A-Za-z0-9._:\/-]*$/'],
        ]);
        $provider = $providers->all()[$data['provider']];

        // Choosing a card sends no model: it is picked afterward.
        if ($request->has('model') && $provider->defaultModel() === '' && blank($data['model'] ?? null)) {
            throw ValidationException::withMessages(['model' => __('Name the model to use with :provider.', ['provider' => $provider->name()])]);
        }

        $settings->choose($provider->id(), $data['model'] ?? null);

        return redirect()->route('settings.show', 'ai')->with('status', 'AI settings saved.');
    }

    /**
     * Load the chosen provider's model list again.
     *
     * @since 0.23.0
     */
    public function refreshModels(AiSettings $settings): RedirectResponse
    {
        $settings->provider()?->refreshModels();

        return redirect()->route('settings.show', 'ai')->with('status', 'Model list refreshed.');
    }

    /**
     * @since 0.23.0
     */
    public function test(AiSettings $settings, ArticleAssistant $assistant): RedirectResponse
    {
        try {
            $assistant->test();
            $message = __(':provider answered with :model.', ['provider' => $settings->provider()?->name(), 'model' => $settings->model()]);
        } catch (AiException $e) {
            $message = $e->getMessage();
        }

        return redirect()->route('settings.show', 'ai')->with('status', $message);
    }

    /**
     * @since 0.22.0
     */
    public function summarise(Request $request, Item $item, ArticleAssistant $assistant): RedirectResponse
    {
        return $this->run($item, fn (): string => $assistant->summarise($item, $request->boolean('again')) ? 'Summary made.' : 'The article has not changed since this summary.');
    }

    /**
     * @since 0.22.0
     */
    public function suggest(Request $request, Item $item, ArticleAssistant $assistant): RedirectResponse
    {
        return $this->run($item, function () use ($request, $item, $assistant): string {
            $asked = $assistant->suggestTags($item, $request->boolean('again'));

            return match (true) {
                $item->withoutOwnTags($item->ai_tags ?? []) === [] => 'There are no new tags to suggest.',
                $asked => 'Tags suggested. Choose which to add.',
                default => 'The article has not changed since these suggestions.',
            };
        });
    }

    /**
     * Add the chosen suggestions. Only stored suggestions can be added, and
     * no tag is ever removed.
     *
     * @since 0.22.0
     */
    public function apply(Request $request, Item $item): RedirectResponse
    {
        $data = $request->validate(['tags' => ['nullable', 'array'], 'tags.*' => ['string']]);
        $chosen = array_values(array_intersect($item->ai_tags ?? [], $data['tags'] ?? []));

        if ($chosen === []) {
            return redirect()->route('items.show', $item)->with('status', 'Choose at least one tag to add.');
        }

        $item->attachTagNames($chosen);
        $item->forceFill(['ai_tags' => array_values(array_diff($item->ai_tags ?? [], $chosen)) ?: null])->save();

        return redirect()->route('items.show', $item)->with('status', 'Tags added.');
    }

    /**
     * @since 0.22.0
     */
    public function destroy(Item $item): RedirectResponse
    {
        $item->forceFill(['ai_summary' => null, 'ai_summary_hash' => null, 'ai_tags' => null, 'ai_tags_hash' => null])->save();

        return redirect()->route('items.show', $item)->with('status', 'Generated text removed.');
    }

    /**
     * @param  callable(): string  $action
     */
    private function run(Item $item, callable $action): RedirectResponse
    {
        try {
            $message = $action();
        } catch (AiException $e) {
            $message = $e->getMessage();
        }

        return redirect()->route('items.show', $item)->with('status', $message);
    }
}
