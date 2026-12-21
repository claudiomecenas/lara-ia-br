<?php

namespace App\Actions\Whatsapp;

use App\Models\WhatsappTemplate;
use App\Services\Whatsapp\MetaTemplate;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Support\MetaTemplateEligibility;

/**
 * "Buscar da Meta" in Modelos de mensagens: the approved templates of the account of the started company at Meta,
 * each with the mark that says whether it can be registered here. A template is marked as registered when a
 * template with the same name and language exists for some number of the company. Only reads: nothing is written
 * at Meta nor in the company.
 */
class ListMetaTemplates
{
    use ReadsWhatsappAccount;

    public const string APPROVED = 'APPROVED';

    public const string REGISTRABLE = 'registrable';

    public const string REGISTERED = 'registered';

    public const string NOT_REGISTRABLE = 'not_registrable';

    public const string ALREADY_REGISTERED = 'Já cadastrado nesta empresa.';

    public function __construct(private WhatsappAccountApi $account) {}

    /**
     * @return list<array{key: string, name: string, language: string, category: string, body: string|null, mark: string, reason: string|null}>
     *
     * @throws WhatsappActionNotAllowed without the token or the account (Meta is not called), or when Meta fails
     */
    public function handle(): array
    {
        $registered = WhatsappTemplate::query()->get(['name', 'language'])
            ->map(fn (WhatsappTemplate $template): string => self::key($template->name, $template->language))
            ->all();

        return array_map(function (MetaTemplate $template) use ($registered): array {
            $key = self::key($template->name, $template->language);
            $reason = MetaTemplateEligibility::reason($template);
            [$mark, $reason] = match (true) {
                $reason !== null => [self::NOT_REGISTRABLE, $reason],
                in_array($key, $registered, true) => [self::REGISTERED, self::ALREADY_REGISTERED],
                default => [self::REGISTRABLE, null],
            };

            return [
                'key' => $key,
                'name' => $template->name,
                'language' => $template->language,
                'category' => MetaTemplateEligibility::category($template)?->label() ?? $template->category,
                'body' => $template->body(),
                'mark' => $mark,
                'reason' => $reason,
            ];
        }, $this->approved());
    }

    /**
     * The approved templates of the account, as Meta gives them.
     *
     * @return list<MetaTemplate>
     *
     * @throws WhatsappActionNotAllowed
     */
    public function approved(): array
    {
        $templates = $this->readAccount($this->account, fn (WhatsappAccountApi $account): array => $account->messageTemplates());

        return array_values(array_filter($templates, fn (MetaTemplate $template): bool => $template->status === self::APPROVED));
    }

    /**
     * How a template is chosen in the list: its name and its language, which together identify it at Meta.
     */
    public static function key(string $name, string $language): string
    {
        return $name.'|'.$language;
    }
}
