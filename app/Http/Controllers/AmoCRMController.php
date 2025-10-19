<?php

namespace App\Http\Controllers;

use AmoCRM\Client\AmoCRMApiClient;
use AmoCRM\Exceptions\AmoCRMApiException;
use League\OAuth2\Client\Token\AccessToken;

class AmoCRMController extends Controller
{
    public function bootstrap()
    {
        $clientId = env('AMO_CLIENT_ID');
        $clientSecret = env('AMO_CLIENT_SECRET');
        $redirectUri = env('AMO_CLIENT_REDIRECT_URI');

        return new AmoCRMApiClient($clientId, $clientSecret, $redirectUri);
    }

    // Error Printer

    public function printError(AmoCRMApiException $e): void
    {
        $errorTitle = $e->getTitle();
        $code = $e->getCode();
        $debugInfo = var_export($e->getLastRequestInfo(), true);

        $error = <<<EOF
        Error: $errorTitle
        Code: $code
        Debug: $debugInfo
        EOF;

        echo '<pre>'.$error.'</pre>';
    }

    // End Error Printer

    // Token Actions

    protected function getTokenFilePath(): string
    {
        return config('amocrm.token_file', storage_path('app/amo/token_info.json'));
    }

    /**
     * @param array $accessToken
     */
    public function saveToken($accessToken)
    {
        $required = ['accessToken', 'refreshToken', 'expires', 'baseDomain'];
        foreach ($required as $k) {
            if (empty($accessToken[$k])) {
                throw new \InvalidArgumentException("Missing token field: {$k}");
            }
        }

        $dir = dirname($this->getTokenFilePath());
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $data = [
            'accessToken' => $accessToken['accessToken'],
            'expires' => $accessToken['expires'],
            'refreshToken' => $accessToken['refreshToken'],
            'baseDomain' => $accessToken['baseDomain'],
        ];

        file_put_contents($this->getTokenFilePath(), json_encode($data));
    }

    /**
     * @return AccessToken
     */
    public function getToken()
    {
        $path = $this->getTokenFilePath();

        if (!file_exists($path)) {
            throw new \RuntimeException('Access token file not found '.$path);
        }

        $accessToken = json_decode(file_get_contents($path), true);

        if (
            isset($accessToken)
            && isset($accessToken['accessToken'])
            && isset($accessToken['refreshToken'])
            && isset($accessToken['expires'])
            && isset($accessToken['baseDomain'])
        ) {
            return new AccessToken([
                'access_token' => $accessToken['accessToken'],
                'refresh_token' => $accessToken['refreshToken'],
                'expires' => $accessToken['expires'],
                'baseDomain' => $accessToken['baseDomain'],
            ]);
        }
    }

    public function get_token()
    {
        session_start();
        $apiClient = $this->bootstrap();

        if (isset($_GET['referer'])) {
            $apiClient->setAccountBaseDomain($_GET['referer']);
        }

        if (!isset($_GET['code'])) {
            $state = bin2hex(random_bytes(16));
            $_SESSION['oauth2state'] = $state;
            if (isset($_GET['button'])) {
                echo $apiClient->getOAuthClient()->getOAuthButton(
                    [
                        'title' => 'Установить интеграцию',
                        'compact' => true,
                        'class_name' => 'className',
                        'color' => 'default',
                        'error_callback' => 'handleOauthError',
                        'state' => $state,
                    ]
                );
                exit;
            } else {
                $authorizationUrl = $apiClient->getOAuthClient()->getAuthorizeUrl([
                    'state' => $state,
                    'mode' => 'post_message',
                ]);
                header('Location: '.$authorizationUrl);
                exit;
            }
        } elseif (empty($_GET['state']) || empty($_SESSION['oauth2state']) || ($_GET['state'] !== $_SESSION['oauth2state'])) {
            unset($_SESSION['oauth2state']);
            exit('Invalid state');
        }

        /*
         * Ловим обратный код
         */

        try {
            $accessToken = $apiClient->getOAuthClient()->getAccessTokenByCode($_GET['code']);

            if (!$accessToken->hasExpired()) {
                $this->saveToken([
                    'accessToken' => $accessToken->getToken(),
                    'refreshToken' => $accessToken->getRefreshToken(),
                    'expires' => $accessToken->getExpires(),
                    'baseDomain' => $apiClient->getAccountBaseDomain(),
                ]);
            }
        } catch (\Exception $e) {
            exit((string) $e);
        }

        $ownerDetails = $apiClient->getOAuthClient()->getResourceOwner($accessToken);

        printf('Hello!');
        var_dump($ownerDetails);

        return;
    }

    public function upload_leads($lead_data)
    {
        $apiClient = $this->bootstrap();
    }
}
