<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

trait MakesDavRequests
{
    /**
     * @param  array<string, string>  $headers
     */
    protected function dav(string $method, string $uri, string $user, string $pass, string $body = '', array $headers = []): TestResponse
    {
        $server = ['HTTP_AUTHORIZATION' => 'Basic '.base64_encode($user.':'.$pass)];

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;

            if (strtolower($name) === 'content-type') {
                $server['CONTENT_TYPE'] = $value;
            }
        }

        return $this->call($method, $uri, [], [], [], $server, $body);
    }
}
