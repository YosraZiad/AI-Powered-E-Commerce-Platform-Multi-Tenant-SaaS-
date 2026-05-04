<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\Http;

class AiAssistantService
{
    public function generateRecommendationsNote(Tenant $tenant, array $products, array $context = []): string
    {
        if (empty($products)) {
            return 'No products matched your current request. Try a broader keyword.';
        }

        $query = trim((string) ($context['query'] ?? ''));
        $seedProduct = $context['seed_product'] ?? null;

        $fallback = $seedProduct
            ? 'These picks are close to the selected product in category relevance and current demand.'
            : 'These picks balance demand, relevance, and current availability for this tenant.';

        $productLines = array_map(function ($product) {
            $name = (string) ($product['name'] ?? 'Unknown');
            $price = (string) ($product['price'] ?? '0');
            $category = (string) ($product['category'] ?? 'General');

            return "- {$name} | {$category} | {$price}";
        }, array_slice($products, 0, 8));

        $system = 'You are an e-commerce recommendation assistant. Keep output under 35 words.';
        $prompt = "Tenant: {$tenant->name}\nSearch query: {$query}\nSeed product: "
            .($seedProduct ? (string) ($seedProduct['name'] ?? '') : 'none')
            ."\nProducts:\n".implode("\n", $productLines)
            ."\nWrite one concise explanation for why these are good recommendations.";

        $response = $this->callOpenAi($system, $prompt);

        return $response ?: $fallback;
    }

    public function generateChatReply(Tenant $tenant, string $message, array $history, array $catalog): string
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return 'Please write your question, and I will help you pick products.';
        }

        $catalogLines = array_map(function ($item) {
            $name = (string) ($item['name'] ?? 'Unknown');
            $price = (string) ($item['price'] ?? '0');
            $category = (string) ($item['category'] ?? 'General');

            return "- {$name} ({$category}) - {$price}";
        }, array_slice($catalog, 0, 10));

        $historyLines = array_map(function ($turn) {
            $role = (string) ($turn['role'] ?? 'user');
            $content = (string) ($turn['content'] ?? '');

            return strtoupper($role).': '.$content;
        }, array_slice($history, -8));

        $system = 'You are a concise shopping assistant for one store tenant. Reply in plain text, 2-4 short lines max.';
        $prompt = "Tenant: {$tenant->name}\nCatalog:\n".implode("\n", $catalogLines)
            ."\nConversation:\n".implode("\n", $historyLines)
            ."\nUser: {$trimmed}\nProvide practical shopping guidance and suggest up to 3 products by name if relevant.";

        $response = $this->callOpenAi($system, $prompt);
        if ($response) {
            return $response;
        }

        return $this->fallbackChatReply($trimmed, $catalog);
    }

    private function callOpenAi(string $system, string $prompt): ?string
    {
        $apiKey = (string) config('services.openai.api_key');
        $model = (string) config('services.openai.model', 'gpt-4o-mini');
        $baseUrl = rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/');

        if ($apiKey === '') {
            return null;
        }

        $response = Http::timeout(15)
            ->withToken($apiKey)
            ->post($baseUrl.'/chat/completions', [
                'model' => $model,
                'temperature' => 0.4,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]);

        if (! $response->ok()) {
            return null;
        }

        $content = data_get($response->json(), 'choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            return null;
        }

        return trim($content);
    }

    private function fallbackChatReply(string $message, array $catalog): string
    {
        $messageLower = mb_strtolower($message);

        if (str_contains($messageLower, 'cheap') || str_contains($messageLower, 'budget') || str_contains($messageLower, 'رخيص')) {
            $sorted = $catalog;
            usort($sorted, fn ($a, $b) => (float) ($a['price'] ?? 0) <=> (float) ($b['price'] ?? 0));
            $top = array_slice($sorted, 0, 3);

            if (! empty($top)) {
                $names = implode(', ', array_map(fn ($p) => (string) $p['name'], $top));
                return "Best budget picks right now: {$names}. Want me to filter by category too?";
            }
        }

        if (str_contains($messageLower, 'recommend') || str_contains($messageLower, 'suggest') || str_contains($messageLower, 'اقترح')) {
            $top = array_slice($catalog, 0, 3);
            if (! empty($top)) {
                $names = implode(', ', array_map(fn ($p) => (string) $p['name'], $top));
                return "Top recommendations for you: {$names}. Tell me your budget and I can narrow this further.";
            }
        }

        return 'I can help with recommendations, budget picks, or product comparison. Tell me your budget and preferred category.';
    }
}
