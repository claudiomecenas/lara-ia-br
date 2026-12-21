<?php

namespace App\Filament\Pages;

use App\Actions\Whatsapp\EnsureWhatsappVerifyToken;
use App\Models\Setting;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Step by step at Meta, from the developer account to the template that reopens a conversation, so the company
 * can fill in Configurações → WhatsApp. Step 6 carries the webhook address and the verification code of the
 * company itself, read the same way the settings screen reads them. Each step has a marked place for its picture;
 * no picture of a real account is stored. Guarded by the same permission as the settings screen.
 */
class WhatsappTutorial extends Page
{
    /** The step that shows the webhook address and the verification code of the company. */
    public const int WEBHOOK_STEP = 6;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Configurações';

    protected static ?string $navigationLabel = 'Tutorial da Meta';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Tutorial da Meta';

    protected static ?string $slug = 'configuracoes/whatsapp/tutorial';

    protected string $view = 'filament.pages.whatsapp-tutorial';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('configureWhatsapp', Setting::class) ?? false;
    }

    /**
     * The eight steps, in order, each with its title and its text.
     *
     * @return list<array{title: string, text: string}>
     */
    public static function steps(): array
    {
        return [
            [
                'title' => 'Criar a conta de desenvolvedor',
                'text' => 'Entre em developers.facebook.com com o perfil do Facebook de quem administra a empresa e crie a conta de desenvolvedor da Meta, aceitando os termos.',
            ],
            [
                'title' => 'Verificar a empresa',
                'text' => 'No Gerenciador de Negócios da Meta (business.facebook.com), abra Configurações do negócio → Central de segurança e envie os documentos da empresa para a verificação. Sem ela, o número fica limitado a poucas conversas por dia.',
            ],
            [
                'title' => 'Criar o aplicativo',
                'text' => 'Em developers.facebook.com, crie um aplicativo do tipo Negócios ligado ao portfólio da empresa e adicione o produto WhatsApp. Em Configurações do aplicativo → Básico, copie a Chave secreta do aplicativo: ela é o "Segredo do aplicativo" de Configurações → WhatsApp.',
            ],
            [
                'title' => 'Gerar o token permanente do usuário de sistema',
                'text' => 'Em Configurações do negócio → Usuários do sistema, crie um usuário de sistema administrador, dê a ele acesso ao aplicativo e à conta do WhatsApp e gere um token sem validade com as permissões whatsapp_business_messaging e whatsapp_business_management. Cole o token no campo "Token de acesso" de Configurações → WhatsApp: ele não aparece de novo.',
            ],
            [
                'title' => 'Registrar o número',
                'text' => 'No produto WhatsApp do aplicativo, em Configuração da API, adicione o número de telefone da empresa e confirme o código que a Meta envia. Copie o identificador da conta do WhatsApp para Configurações → WhatsApp e, depois de salvar, use "Testar conexão" para ver os números da conta.',
            ],
            [
                'title' => 'Colar o webhook e o código de verificação',
                'text' => 'No produto WhatsApp do aplicativo, em Configuração → Webhook, clique em Editar e cole o endereço e o código de verificação abaixo, que são desta empresa. A Meta confere os dois na hora de salvar.',
            ],
            [
                'title' => 'Assinar os eventos de mensagens',
                'text' => 'Ainda em Configuração → Webhook, em Campos do webhook, assine o campo messages. Sem essa assinatura, as mensagens dos clientes e os avisos de entrega não chegam.',
            ],
            [
                'title' => 'Criar o modelo de retomada',
                'text' => 'No Gerenciador do WhatsApp, crie um modelo de mensagem para retomar a conversa depois de 24 horas sem resposta do cliente e espere a aprovação da Meta. Depois, cadastre-o em Modelos de mensagens.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'steps' => self::steps(),
            'webhookStep' => self::WEBHOOK_STEP,
            'webhookUrl' => route('webhooks.whatsapp'),
            'verifyToken' => app(EnsureWhatsappVerifyToken::class)->handle(),
            'settingsUrl' => WhatsappSettings::getUrl(),
        ];
    }
}
