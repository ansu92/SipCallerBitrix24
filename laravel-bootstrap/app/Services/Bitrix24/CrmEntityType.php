<?php

declare(strict_types=1);

namespace App\Services\Bitrix24;

/**
 * entityTypeId de las entidades CRM clásicas de Bitrix24 (los que acepta crm.item.*).
 */
enum CrmEntityType: int
{
    case Lead = 1;
    case Deal = 2;
    case Contact = 3;
    case Company = 4;

    /** Nombre en los métodos REST clásicos: crm.lead.update, crm.deal.userfield.add... */
    public function apiName(): string
    {
        return strtolower($this->name);
    }

    /**
     * Tipo a partir del document_id que envía bizproc, p. ej. "CCrmDocumentLead".
     * Devuelve null si no se reconoce: antes se suponía Lead sin avisar (auditoría H5).
     */
    public static function fromDocumentType(string $documentType): ?self
    {
        return match (true) {
            str_ends_with($documentType, 'CCrmDocumentLead') => self::Lead,
            str_ends_with($documentType, 'CCrmDocumentDeal') => self::Deal,
            str_ends_with($documentType, 'CCrmDocumentContact') => self::Contact,
            str_ends_with($documentType, 'CCrmDocumentCompany') => self::Company,
            default => null,
        };
    }
}
