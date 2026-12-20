<?php

declare(strict_types=1);

namespace BeautyVan\Http;

use JsonException;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;

final class JsonRequest
{
    /**
     * @param list<string> $fields
     * @return array<string, mixed>
     */
    public static function object(ServerRequestInterface $request, array $fields): array
    {
        $type = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'), 2)[0]));
        if ($type !== 'application/json') {
            throw new HttpProblem(415, 'unsupported_media_type', 'Send a JSON request.');
        }

        $stream = $request->getBody();
        $contents = '';
        while (strlen($contents) < 4097 && !$stream->eof()) {
            $chunk = $stream->read(4097 - strlen($contents));
            if ($chunk === '') {
                break;
            }
            $contents .= $chunk;
        }
        if (strlen($contents) > 4096) {
            throw new HttpProblem(413, 'request_too_large', 'The request is too large.');
        }

        try {
            $data = json_decode($contents, false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpProblem(400, 'invalid_json', 'Send a valid JSON object.');
        }
        if (!$data instanceof stdClass || array_diff(array_keys(get_object_vars($data)), $fields) !== []) {
            throw new HttpProblem(400, 'invalid_request', 'The request contains unsupported fields.');
        }

        return get_object_vars($data);
    }
}
