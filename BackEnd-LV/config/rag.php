<?php

return [
    'mode' => env('RAG_MODE', env('OPENAI_API_KEY') ? 'openai' : 'search'),
    'api_key' => env('OPENAI_API_KEY'),
    'embedding_model' => env('RAG_EMBEDDING_MODEL', 'text-embedding-3-small'),
    'answer_model' => env('RAG_ANSWER_MODEL', 'gpt-6-luna'),
    'dimensions' => 1536,
    'max_upload_kb' => 10240,
    'max_document_characters' => 100000,
];
