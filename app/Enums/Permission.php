<?php

namespace App\Enums;

/**
 * Fixed list of permissions the panel checks. Roles are data; permissions are code.
 */
enum Permission: string
{
    case DeleteRecords = 'excluir_registros';
    case ManageUsers = 'gerenciar_usuarios';
    case ViewRoles = 'ver_papeis';
    case ManageRoles = 'gerenciar_papeis';
    case ManageWhatsapp = 'gerenciar_whatsapp';
    case TeachAi = 'ensinar_ia';
    case ExportContacts = 'exportar_contatos';
    case MergeContacts = 'unir_contatos';
    case ConfigureWhatsapp = 'configurar_whatsapp';
    case ConfigureAi = 'configurar_ia';

    public function label(): string
    {
        return match ($this) {
            self::DeleteRecords => 'Excluir contatos, conversas, etapas e motivos',
            self::ManageUsers => 'Criar, editar e excluir usuários',
            self::ViewRoles => 'Ver papéis e suas permissões',
            self::ManageRoles => 'Criar, editar e excluir papéis',
            self::ManageWhatsapp => 'Cadastrar números e modelos do WhatsApp',
            self::TeachAi => 'Ensinar a IA (conhecimento das campanhas)',
            self::ExportContacts => 'Exportar a lista de e-mails dos contatos',
            self::MergeContacts => 'Unir contatos e trocar telefone de cliente',
            self::ConfigureWhatsapp => 'Configurar a conta do WhatsApp da empresa',
            self::ConfigureAi => 'Configurar a IA da empresa',
        };
    }
}
