<?php


final class Func
{
    public static string $configFile = 'config.json';
	
	public static string $globalDir = __DIR__ . '/data';

	public static function apiKeyFile(): string
	{
		return rtrim(self::$globalDir, '/\\') . '/apikey.json';
	}

	public static function apiKey(string $key, ?string $fileName = null): mixed
	{
		$file = $fileName ?? self::apiKeyFile();
		return self::save($key, $file);
	}

	public static function getApiKey(string $key, mixed $default = null, ?string $fileName = null): mixed
	{
		$file = $fileName ?? self::apiKeyFile();
		if (!is_file($file)) {
			return $default;
		}

		$decoded = json_decode((string) file_get_contents($file), true);
		if (!is_array($decoded) || !array_key_exists($key, $decoded)) {
			return $default;
		}

		return $decoded[$key];
	}
    public static function save(string $key, ?string $fileName = null): mixed
    {
        $key = trim($key);
        if ($key === '') {
            exit("Key required\n");
        }

        $file = $fileName !== null && trim($fileName) !== ''
            ? trim($fileName)
            : self::$configFile;

        $dir = dirname($file);
        if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $config = [];
        if (file_exists($file)) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (is_array($decoded)) {
                $config = $decoded;
            }
        }

        if (array_key_exists($key, $config) && $config[$key] !== '') {
            return $config[$key];
        }

        $input = trim((string) readline("Input $key : "));
        if ($input === '') {
            exit("$key required\n");
        }

        $decodedInput = json_decode($input, true);
        $value = (json_last_error() === JSON_ERROR_NONE && is_array($decodedInput))
            ? $decodedInput
            : $input;

        $config[$key] = $value;

        file_put_contents(
            $file,
            (string) json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        return $value;
    }

    public static function remove(string $key, ?string $fileName = null): bool
    {
        $key = trim($key);
        if ($key === '') {
            return false;
        }

        $file = $fileName !== null && trim($fileName) !== ''
            ? trim($fileName)
            : self::$configFile;

        if (!file_exists($file)) {
            return false;
        }

        $config = json_decode((string) file_get_contents($file), true);
        if (!is_array($config) || !array_key_exists($key, $config)) {
            return false;
        }

        unset($config[$key]);

        file_put_contents(
            $file,
            (string) json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        return true;
    }

    public static function replace(string $key, mixed $value, ?string $fileName = null): mixed
    {
        $key = trim($key);
        if ($key === '') {
            return null;
        }

        $file = $fileName !== null && trim($fileName) !== ''
            ? trim($fileName)
            : self::$configFile;

        $dir = dirname($file);
        if ($dir !== '' && $dir !== '.' && !is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $config = [];
        if (is_file($file)) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (is_array($decoded)) {
                $config = $decoded;
            }
        }

        unset($config[$key]);
        $config[$key] = $value;

        file_put_contents(
            $file,
            (string) json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );

        return $value;
    }
}
