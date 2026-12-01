<?php

namespace App\Services\Tracking;

/** Reads the browser, operating system and kind of device from what the browser tells us. */
class Device
{
    /** @return array{device_type:string,device_model:?string,browser:string,os:string} */
    public static function parse(?string $agent, array $hints = []): array
    {
        $agent = (string) $agent;

        $browser = 'Unknown browser';
        // Order matters: most browsers also claim to be Chrome or Safari
        foreach (['Edg(?:e|A|iOS)?' => 'Edge', 'OPR|Opera' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'UCBrowser' => 'UC Browser',
            'Firefox|FxiOS' => 'Firefox', 'CriOS|Chrome' => 'Chrome', 'Version' => 'Safari', 'MSIE |Trident.*rv:' => 'Internet Explorer',
            'curl' => 'curl', 'PostmanRuntime' => 'Postman'] as $pattern => $name) {
            if (preg_match('#(?:'.$pattern.')[/: ]?(\d+)?#i', $agent, $m)) {
                $browser = trim($name.' '.($m[1] ?? ''));
                break;
            }
        }

        $os = 'Unknown system';
        $model = null;
        if (preg_match('/Windows NT (\d+\.\d+)/', $agent, $m)) {
            $os = ['10.0' => 'Windows 10/11', '6.3' => 'Windows 8.1', '6.2' => 'Windows 8', '6.1' => 'Windows 7'][$m[1]] ?? 'Windows';
        } elseif (preg_match('/Android ([\d.]+)(?:;\s*([^;)]+))?/', $agent, $m)) {
            $os = 'Android '.$m[1];
            $model = isset($m[2]) && trim($m[2]) !== 'K' ? trim(preg_replace('/ Build.*$/', '', $m[2])) : null;
        } elseif (preg_match('/(iPhone|iPad|iPod).*?OS (\d+)/', $agent, $m)) {
            $os = 'iOS '.$m[2];
            $model = $m[1];
        } elseif (str_contains($agent, 'Mac OS X')) {
            $os = 'macOS';
        } elseif (str_contains($agent, 'CrOS')) {
            $os = 'ChromeOS';
        } elseif (str_contains($agent, 'Linux')) {
            $os = 'Linux';
        }

        // Newer browsers hide the exact version and model in the user agent but give them as "client hints"
        if (! empty($hints['model'])) {
            $model = mb_substr((string) $hints['model'], 0, 120);
        }
        if (($hints['platform'] ?? '') === 'Windows' && ! empty($hints['platformVersion'])) {
            $os = (int) $hints['platformVersion'] >= 13 ? 'Windows 11' : 'Windows 10';
        } elseif (($hints['platform'] ?? '') === 'Android' && ! empty($hints['platformVersion'])) {
            $os = 'Android '.mb_substr((string) $hints['platformVersion'], 0, 10);
        }

        $type = match (true) {
            (bool) preg_match('/bot|crawl|spider|curl|Postman/i', $agent) => 'Automated',
            (bool) preg_match('/iPad|Tablet/i', $agent) || (str_contains($agent, 'Android') && ! str_contains($agent, 'Mobile')) => 'Tablet',
            (bool) preg_match('/Mobi|iPhone|iPod/i', $agent) => 'Phone',
            $agent === '' => 'Unknown',
            default => 'Computer',
        };

        return ['device_type' => $type, 'device_model' => $model, 'browser' => $browser, 'os' => $os];
    }
}
