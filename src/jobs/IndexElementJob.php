<?php
/**
 * Elasticsearch plugin for Craft CMS 3.x
 *
 * Bring the power of Elasticsearch to you Craft 3 CMS project
 *
 * @link      https://www.lahautesociete.com
 * @copyright Copyright (c) 2018 La Haute Société
 */

namespace lhs\elasticsearch\jobs;

use Craft;
use craft\queue\BaseJob;
use lhs\elasticsearch\Elasticsearch;
use lhs\elasticsearch\exceptions\IndexableElementModelException;
use lhs\elasticsearch\models\IndexableElementModel;
use lhs\elasticsearch\records\ElasticsearchRecord;

/**
 * Reindex a single entry
 */
class IndexElementJob extends BaseJob
{
    /** @var int Id of the site */
    public $siteId;

    /*** @var int Id of the element to index */
    public $elementId;

    /*** @var string Type of Element to index */
    public $type;

    /**
     * @inheritdoc
     */
    public function execute($queue): void
    {
        $sites = Craft::$app->getSites();
        $site = $sites->getSiteById($this->siteId);
        $sites->setCurrentSite($site);

        $model = new IndexableElementModel();
        $model->elementId = $this->elementId;
        $model->siteId = $this->siteId;
        $model->type = $this->type;

        try {
            $element = $model->getElement();
        } catch (IndexableElementModelException $e) {
            Craft::warning("Element #{$this->elementId} (site #{$this->siteId}) not found, removing from Elasticsearch index", __METHOD__);
            try {
                ElasticsearchRecord::$siteId = $this->siteId;
                Elasticsearch::getInstance()->elementIndexerService->deleteDocument((int)$this->elementId);
            } catch (\yii\elasticsearch\Exception $deleteException) {
                Craft::warning("Element #{$this->elementId} not found in Elasticsearch index either, skipping", __METHOD__);
            }
            return;
        }

        Elasticsearch::getInstance()->elementIndexerService->indexElement($element);
    }

    /**
     * Returns a default description for [[getDescription()]], if [[description]] isn’t set.
     * @return string The default task description
     */
    protected function defaultDescription(): string
    {
        $type = ($pos = strrpos($this->type, '\\')) ? substr($this->type, $pos + 1) : $this->type;

        return Craft::t(
            Elasticsearch::PLUGIN_HANDLE,
            sprintf(
                'Index %s #%d (site #%d) in Elasticsearch',
                $type,
                $this->elementId,
                $this->siteId
            )
        );
    }

    /**
     * Auto-retry on SIGTERM worker kills (e.g. deploy stops supervisor).
     */
    public function canRetry($attempt, $error)
    {
        return $attempt < 3 && ReIndexElementsJob::isSignalTermination($error);
    }
}
