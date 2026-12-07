<?php

/**
 * Faux serveur LSP pour les tests : implémente le strict nécessaire.
 * Framing Content-Length, initialize, didOpen (diagnostic), shutdown.
 */

declare(strict_types=1);

/** @return array<string, mixed>|null */
function readMessage(): ?array
{
    $header = '';
    while (($line = fgets(STDIN)) !== false) {
        $header .= $line;
        if (trim($line) === '') {
            break;
        }
    }

    if (!preg_match('/Content-Length:\s*(\d+)/i', $header, $matches)) {
        return null;
    }

    $length = (int) $matches[1];
    $body = '';
    while (strlen($body) < $length) {
        $chunk = fread(STDIN, $length - strlen($body));
        if ($chunk === false || $chunk === '') {
            return null;
        }
        $body .= $chunk;
    }

    $decoded = json_decode($body, true);
    return is_array($decoded) ? $decoded : null;
}

/** @param array<string, mixed> $message */
function sendMessage(array $message): void
{
    $json = json_encode($message, JSON_UNESCAPED_SLASHES);
    fwrite(STDOUT, 'Content-Length: ' . strlen($json) . "\r\n\r\n" . $json);
    fflush(STDOUT);
}

while (($message = readMessage()) !== null) {
    $method = (string) ($message['method'] ?? '');
    $id = $message['id'] ?? null;

    switch ($method) {
        case 'initialize':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'capabilities' => [
                        'textDocumentSync' => 1,
                        'completionProvider' => new stdClass(),
                    ],
                ],
            ]);
            break;

        case 'initialized':
            break;

        case 'textDocument/didOpen':
            sendMessage([
                'jsonrpc' => '2.0',
                'method' => 'textDocument/publishDiagnostics',
                'params' => [
                    'uri' => $message['params']['textDocument']['uri'] ?? '',
                    'diagnostics' => [
                        [
                            'range' => [
                                'start' => ['line' => 0, 'character' => 0],
                                'end' => ['line' => 0, 'character' => 1],
                            ],
                            'severity' => 1,
                            'message' => 'diagnostic factice',
                        ],
                    ],
                ],
            ]);
            break;

        case 'textDocument/definition':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'uri' => 'file:///tmp/def.php',
                    'range' => [
                        'start' => ['line' => 7, 'character' => 3],
                        'end' => ['line' => 7, 'character' => 9],
                    ],
                ],
            ]);
            break;

        case 'textDocument/references':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    [
                        'uri' => 'file:///tmp/a.php',
                        'range' => [
                            'start' => ['line' => 1, 'character' => 2],
                            'end' => ['line' => 1, 'character' => 8],
                        ],
                    ],
                    [
                        'uri' => 'file:///tmp/b.php',
                        'range' => [
                            'start' => ['line' => 4, 'character' => 0],
                            'end' => ['line' => 4, 'character' => 6],
                        ],
                    ],
                ],
            ]);
            break;

        case 'textDocument/rename':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'changes' => [
                        'file:///tmp/a.php' => [[
                            'range' => [
                                'start' => ['line' => 1, 'character' => 2],
                                'end' => ['line' => 1, 'character' => 8],
                            ],
                            'newText' => (string) ($message['params']['newName'] ?? 'renamed'),
                        ]],
                    ],
                ],
            ]);
            break;

        case 'textDocument/codeAction':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    [
                        'title' => 'Corriger le nom',
                        'kind' => 'quickfix',
                        'edit' => [
                            'changes' => [
                                'file:///tmp/a.php' => [[
                                    'range' => [
                                        'start' => ['line' => 0, 'character' => 0],
                                        'end' => ['line' => 0, 'character' => 1],
                                    ],
                                    'newText' => 'fixed',
                                ]],
                            ],
                        ],
                    ],
                    [
                        'title' => 'Commande sans édition',
                        'kind' => 'refactor',
                    ],
                    [
                        'title' => 'Commande avec édition',
                        'kind' => 'refactor.rewrite',
                        'command' => [
                            'title' => 'Appliquer',
                            'command' => 'demo.apply',
                            'arguments' => ['alpha'],
                        ],
                    ],
                ],
            ]);
            break;

        case 'workspace/executeCommand':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'changes' => [
                        'file:///tmp/cmd.php' => [[
                            'range' => [
                                'start' => ['line' => 0, 'character' => 0],
                                'end' => ['line' => 0, 'character' => 1],
                            ],
                            'newText' => 'commande',
                        ]],
                    ],
                ],
            ]);
            break;

        case 'textDocument/rangeFormatting':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [[
                    'range' => [
                        'start' => ['line' => 0, 'character' => 0],
                        'end' => ['line' => 0, 'character' => 5],
                    ],
                    'newText' => 'FORMATTED',
                ]],
            ]);
            break;

        case 'textDocument/hover':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'contents' => [
                        'kind' => 'markdown',
                        'value' => 'Documentation de strlen',
                    ],
                ],
            ]);
            break;

        case 'textDocument/signatureHelp':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'signatures' => [[
                        'label' => 'strlen(string $string): int',
                        'documentation' => 'Retourne la longueur.',
                        'parameters' => [['label' => '$string']],
                    ]],
                    'activeSignature' => 0,
                    'activeParameter' => 0,
                ],
            ]);
            break;

        case 'textDocument/documentSymbol':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [[
                    'name' => 'maFonction',
                    'kind' => 12,
                    'range' => [
                        'start' => ['line' => 2, 'character' => 0],
                        'end' => ['line' => 8, 'character' => 1],
                    ],
                    'selectionRange' => [
                        'start' => ['line' => 2, 'character' => 9],
                        'end' => ['line' => 2, 'character' => 19],
                    ],
                    'children' => [[
                        'name' => '$variable',
                        'kind' => 13,
                        'range' => [
                            'start' => ['line' => 3, 'character' => 4],
                            'end' => ['line' => 3, 'character' => 12],
                        ],
                        'selectionRange' => [
                            'start' => ['line' => 3, 'character' => 4],
                            'end' => ['line' => 3, 'character' => 12],
                        ],
                    ]],
                ]],
            ]);
            break;

        case 'textDocument/completion':
            sendMessage([
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'isIncomplete' => false,
                    'items' => [
                        [
                            'label' => 'strlen',
                            'kind' => 3,
                            'detail' => 'int strlen(string $string)',
                            'insertText' => 'strlen',
                        ],
                        [
                            'label' => 'str_replace',
                            'kind' => 3,
                            'detail' => 'string str_replace(...)',
                            'insertText' => 'str_replace',
                        ],
                    ],
                ],
            ]);
            break;

        case 'shutdown':
            sendMessage(['jsonrpc' => '2.0', 'id' => $id, 'result' => null]);
            break;

        case 'exit':
            exit(0);
    }
}
