<?php

namespace modules\poursuiteetude\resources;

use core\Resource;
use models\poursuiteetude\MessageAmbassadeur;
use models\poursuiteetude\QuestionAmbassadeur;

/**
 * @property QuestionAmbassadeur[] $resource
 */
class ConvAmbaResource extends Resource
{
    /**
     * @param QuestionAmbassadeur[] $data
     */
    public function __construct(array $data = [])
    {
        parent::__construct($data);
    }

    public function toArray(): array
    {
        return [
            'conversations' => array_map(function (QuestionAmbassadeur $conv): array {
                return [
                    'id' => $conv->QUA_ID,
                    'student_id' => $conv->PER_ID,
                    'ambassador_id' => $conv->PER_ID_1,
                    'object' => $conv->QUA_OBJET,
                    'created_at' => $conv->QUA_DATE_CREATION,
                    'status' => $conv->QUA_STATUT,
                    'messages' => array_map(function (MessageAmbassadeur $msg): array {
                        return [
                            'id' => $msg->MSG_ID,
                            'author_id' => $msg->PER_ID,
                            'content' => $msg->MSG_CONTENU,
                            'created_at' => $msg->MSG_DATE,
                        ];
                    }, $conv->getMessages()),
                ];
            }, $this->resource),
        ];
    }
}