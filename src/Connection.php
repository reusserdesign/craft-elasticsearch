<?php

namespace lhs\elasticsearch;

/**
 * Connection that matches its request format to the server it is talking to.
 *
 * yii2-elasticsearch builds typed URLs and bodies unless told the server is 7 or
 * newer, and Elasticsearch 8+ rejects those. The version is read from the server
 * each time the connection opens, so a node can be upgraded without a config
 * change or a deployment.
 */
class Connection extends \yii\elasticsearch\Connection
{
    /**
     * @var string|null Version number reported by the server, set when the connection opens
     */
    public $serverVersion;

    /**
     * @inheritdoc
     */
    public function open()
    {
        if ($this->activeNode !== null) {
            return;
        }

        parent::open();

        try {
            $info = $this->get([]);
        } catch (\Exception $e) {
            // Don't leave the connection open with a guessed version
            $this->close();
            throw $e;
        }

        $this->serverVersion = (string)($info['version']['number'] ?? '');
        $major = (int)$this->serverVersion;
        $this->dslVersion = $major >= 7 ? $major : 5;
    }

    /**
     * @inheritdoc
     */
    public function getQueryBuilder()
    {
        // Queries are built before the first request, and depend on dslVersion
        $this->open();

        return parent::getQueryBuilder();
    }
}
