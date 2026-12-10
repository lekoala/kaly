<?php

declare(strict_types=1);

namespace ContextualAccess\Application;

use ContextualAccess\Domain\Document;

final readonly class DocumentPayload
{
    /** @return array{id:string,organization:string,title:string,status:string} */
    public static function document(Document $document): array
    {
        return [
            'id' => $document->id->value,
            'organization' => $document->organizationId->value,
            'title' => $document->title,
            'status' => $document->status->value,
        ];
    }

    /**
     * @param array{items:list<Document>,total:int,page:int,pageSize:int} $page
     * @return array{items:list<array{id:string,organization:string,title:string,status:string}>,total:int,page:int,pageSize:int}
     */
    public static function page(array $page): array
    {
        return [
            'items' => array_map(self::document(...), $page['items']),
            'total' => $page['total'],
            'page' => $page['page'],
            'pageSize' => $page['pageSize'],
        ];
    }
}
