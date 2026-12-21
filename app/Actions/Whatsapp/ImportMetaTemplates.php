<?php

namespace App\Actions\Whatsapp;

use App\Models\WhatsappNumber;
use App\Models\WhatsappTemplate;
use App\Support\MetaTemplateEligibility;
use Illuminate\Support\Facades\DB;

/**
 * "Buscar da Meta" in Modelos de mensagens: registers the chosen approved templates of the account for the chosen
 * number. It reads Meta again and creates only what came from it approved, is registrable under
 * `MetaTemplateEligibility` and does not exist yet for the same number, name and language. Only reads Meta:
 * nothing is written there.
 */
class ImportMetaTemplates
{
    public const string UNKNOWN_NUMBER = 'Escolha um número cadastrado nesta empresa para os modelos.';

    public function __construct(private ListMetaTemplates $list) {}

    /**
     * @param  array<int|string, mixed>  $templates  keys of the chosen templates, as `ListMetaTemplates::key()` makes them
     * @return int how many templates were created
     *
     * @throws WhatsappActionNotAllowed when the number is not registered (Meta is not called), without the token or
     *                                  the account, or when Meta fails
     */
    public function handle(array $templates, int $whatsappNumberId): int
    {
        $number = WhatsappNumber::query()->find($whatsappNumberId)
            ?? throw new WhatsappActionNotAllowed(self::UNKNOWN_NUMBER);

        $chosen = array_map(fn (mixed $key): string => is_scalar($key) ? (string) $key : '', $templates);
        $approved = $this->list->approved();

        return DB::transaction(function () use ($approved, $chosen, $number): int {
            $created = 0;

            foreach ($approved as $template) {
                if (! in_array(ListMetaTemplates::key($template->name, $template->language), $chosen, true)
                    || MetaTemplateEligibility::reason($template) !== null) {
                    continue;
                }

                $data = MetaTemplateEligibility::data($template);

                $exists = WhatsappTemplate::query()
                    ->where('whatsapp_number_id', $number->id)
                    ->where('name', $data['name'])
                    ->where('language', $data['language'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                WhatsappTemplate::query()->create([...$data, 'whatsapp_number_id' => $number->id, 'is_active' => true]);
                $created++;
            }

            return $created;
        });
    }
}
