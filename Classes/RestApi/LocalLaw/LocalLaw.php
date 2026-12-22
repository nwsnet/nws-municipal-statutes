<?php
/***************************************************************
 *  Copyright notice
 *
 *  (c) 2019 Dirk Meinke <typo3@die-netzwerkstatt.de>, die NetzWerkstatt GmbH & Co. KG
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

namespace Nwsnet\NwsMunicipalStatutes\RestApi\LocalLaw;

use DateTime;
use Exception;
use Nwsnet\NwsMunicipalStatutes\RestApi\LocalLaw\Controller\Category;
use Nwsnet\NwsMunicipalStatutes\RestApi\LocalLaw\Controller\LegalNorm;
use Nwsnet\NwsMunicipalStatutes\RestApi\LocalLaw\Controller\Legislator;
use Nwsnet\NwsMunicipalStatutes\RestApi\LocalLaw\Controller\Structure;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Provides functions for the compilation of regulations, legislators and structures
 *
 * @package    Infodienste Rest-API (Local law)
 * @subpackage nws_municipal_statutes
 *
 */
class LocalLaw extends AbstractLocalLaw
{
    /**
     * @var Category
     */
    protected Category $category;

    /**
     * @var LegalNorm
     */
    protected LegalNorm $legalNorm;

    /**
     * @var Legislator
     */
    protected Legislator $legislator;

    /**
     * @var Structure
     */
    protected Structure $structure;

    /**
     * Initializes the FullRest Api for the Category object
     *
     * @return Category
     */
    public function category(): Category
    {
        if (empty($this->category)) {
            $this->category = GeneralUtility::makeInstance(Category::class, $this->config);
        }

        return $this->category;
    }

    /**
     * Initializes the FullRest Api for the LegalNorm object
     *
     * @return LegalNorm
     */
    public function legalNorm(): LegalNorm
    {
        if (empty($this->legalNorm)) {
            $this->legalNorm = GeneralUtility::makeInstance(LegalNorm::class, $this->config);
        }

        return $this->legalNorm;
    }

    /**
     * Initializes the FullRest Api for the Legislator object
     *
     * @return Legislator
     */
    public function legislator(): Legislator
    {
        if (empty($this->legislator)) {
            $this->legislator = GeneralUtility::makeInstance(Legislator::class, $this->config);
        }

        return $this->legislator;
    }

    /**
     * Initializes the FullRest Api for the Structure object
     *
     * @return Structure
     */
    public function structure(): Structure
    {
        if (empty($this->structure)) {
            $this->structure = GeneralUtility::makeInstance(Structure::class, $this->config);
        }

        return $this->structure;
    }

    /**
     * Finds the legislator with the ID and returns the full record
     *
     * @param array $items
     * @return array
     */
    public function getLegalNormByLegislatorId(array $items): array
    {
        $cacheIdentifier = md5(
            $this->jsonEncode($items).'-'.__FUNCTION__
        );
        if ($this->cacheInstance->has($cacheIdentifier)) {
            $legislators = $this->cacheInstance->get($cacheIdentifier);
        } else {
            $count = $items['count'];
            foreach ($items['results'] as $legislator) {
                $filter = array(
                    'legislatorIds' => [$legislator],
                    'selectAttributes' => array(
                        'id',
                    ),
                );
                $data = $this->legalNorm()->find($filter)->getJsonDecode();
                if ($data['count'] == 0) {
                    $count -= 1;
                } else {
                    $legislators['results'][]['object'] = $this->legislator()->findById($legislator)->getJsonDecode();
                }
            }
            $legislators['count'] = $count;
            $this->cacheInstance->set($cacheIdentifier, $legislators, array('callRestApi'));
        }

        return $legislators;
    }

    /**
     * Merges the legislators with their territories and only pays back the existing legislators
     *
     * @param array $areas
     * @return array
     */
    public function mergeLegislatorByAreas(array $areas): array
    {
        $cacheIdentifier = md5(
            $this->jsonEncode($areas).'-'.__FUNCTION__
        );
        if ($this->cacheInstance->has($cacheIdentifier)) {
            $legislators = $this->cacheInstance->get($cacheIdentifier);
        } else {
            $filter = array(
                'sortAttribute' => array('name'),
            );
            $legislatorsItems = $this->legislator()->findAll($filter)->getJsonDecode();
            $count = isset($legislatorsItems['count']) && $legislatorsItems['count'] > 0 ? $legislatorsItems['count'] : 0;
            if (isset($legislatorsItems['count']) && $legislatorsItems['count'] > 0) {
                foreach ($legislatorsItems['results'] as $legislator) {
                    if ($this->checkAreaId($legislator['object']['areas'], $areas)) {
                        $filter = array(
                            'legislatorIds' => [$legislator['object']['id']],
                            'selectAttributes' => array(
                                'id',
                            ),
                        );
                        $data = $this->legalNorm()->find($filter)->getJsonDecode();
                        if ($data['count'] == 0) {
                            $count -= 1;
                        } else {
                            $legislators['results'][]['object'] = $legislator['object'];
                        }
                    } else {
                        $count -= 1;
                    }
                }
            }
            $legislators['count'] = $count;
            $this->cacheInstance->set($cacheIdentifier, $legislators, array('callRestApi'));
        }

        return $legislators;
    }

    /**
     * Picked the areas based on the legislator ID
     *
     * @param array $items
     * @return array
     */
    public function getAreasByLegislatorId(array $items): array
    {
        $cacheIdentifier = md5(
            $this->jsonEncode($items).'-'.__FUNCTION__
        );
        if ($this->cacheInstance->has($cacheIdentifier)) {
            $areas = $this->cacheInstance->get($cacheIdentifier);
        } else {
            $areas = array();
            foreach ($items['results'] as $legislator) {
                $data = $this->legislator()->findById($legislator)->getJsonDecode();
                foreach ($data['areas'] as $value) {
                    $areas[$value['id']] = $legislator;
                }
            }
            $this->cacheInstance->set($cacheIdentifier, $areas, array('callRestApi'));
        }

        return $areas;
    }

    /**
     * Check if the area is present in the selection
     *
     * @param array $area
     * @param array $areas
     * @return bool
     */
    protected function checkAreaId(array $area, array $areas): bool
    {
        foreach ($area as $value) {
            if (array_key_exists($value['id'], $areas)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Finds the legislators have deposited the rules
     *
     * @param array $legislators
     * @return array
     */
    public function getLegalNormByLegislator(array $legislators): array
    {
        $cacheIdentifier = md5(
            $this->jsonEncode($legislators).'-'.__FUNCTION__
        );
        if ($this->cacheInstance->has($cacheIdentifier)) {
            $legislators = $this->cacheInstance->get($cacheIdentifier);
        } else {
            $count = $legislators['count'];
            foreach ($legislators['results'] as $key => $legislator) {
                $filter = array(
                    'legislatorIds' => [$legislator['object']['id']],
                    'selectAttributes' => array(
                        'id',
                    ),
                );
                $data = $this->legalNorm()->find($filter)->getJsonDecode();
                if ($data['count'] == 0) {
                    $count -= 1;
                    unset($legislators['results'][$key]);
                }
            }
            $legislators['count'] = $count;
            $this->cacheInstance->set($cacheIdentifier, $legislators, array('callRestApi'));
        }

        return $legislators;
    }

    /**
     * Adds the legal norms to the corresponding structure
     *
     * @param integer $legislatorId
     * @param array $legalNorm
     * @return array
     * @throws Exception
     */
    public function getStructureByAllLegalNorm(int $legislatorId, array $legalNorm): array
    {
        $cacheIdentifier = md5(
            $legislatorId.'-'.$this->jsonEncode($legalNorm).'-'.__FUNCTION__
        );
        if ($this->cacheInstance->has($cacheIdentifier)) {
            $structure = $this->cacheInstance->get($cacheIdentifier);
        } else {
            $legalNorm = $this->filterLegalNormByNormScope($legalNorm);
            $structure = array();
            $filter = array(
                'legislatorId' => $legislatorId,
            );
            $result = $this->structure()->find($filter)->getJsonDecode();
            if ($result['count'] == 1) {
                $structure = $result['results'][0]['object'];
            }

            if (isset($structure['legislator']['legislator']['id'])) {
                $structure['legislator']['id'] = $structure['legislator']['legislator']['id'];
            }
            foreach ($structure['structure']['subStructurNodes'] as $key => $data) {
                $dataCheck = $this->getAllLegalNormByStructureId($data['id'], $legalNorm);
                if (count($dataCheck) > 0) {
                    $structure['structure']['subStructurNodes'][$key]['legalNorm'] = $dataCheck;
                } else {
                    unset($structure['structure']['subStructurNodes'][$key]);
                }
            }
            $structure['count'] = $legalNorm['count'];
            $this->cacheInstance->set($cacheIdentifier, $structure, array('callRestApi'));
        }

        return $structure;
    }

    /**
     * Determines the structure name and saves it to the legal norm
     *
     * @param $legislatorId
     * @param array $legalNorm
     * @return array
     * @throws Exception
     */
    public function getLegalNormByStructure($legislatorId, array $legalNorm): array
    {
        $cacheIdentifier = md5(
            $legislatorId.'-'.$this->jsonEncode($legalNorm).'-'.__FUNCTION__
        );
        if ($this->cacheInstance->has($cacheIdentifier)) {
            $legalNorm = $this->cacheInstance->get($cacheIdentifier);
        } else {
            $legalNorm = $this->filterLegalNormByNormScope($legalNorm);
            $structure = array();
            $filter = array(
                'legislatorId' => $legislatorId,
            );
            $result = $this->structure()->find($filter)->getJsonDecode();
            if ($result['count'] == 1) {
                $structure = $result['results'][0]['object']['structure']['subStructurNodes'];
                $legalNorm['id'] = $result['results'][0]['object']['id'];
                $legalNorm['name'] = $result['results'][0]['object']['name'];
                $legalNorm['legislator'] = $result['results'][0]['object']['legislator'];
                $legalNorm['legislator']['id'] = $result['results'][0]['object']['legislator']['legislator']['id'] ?? 0;
            }
            $count = 0;
            foreach ($legalNorm['results'] as $items) {
                $legalNorm['results'][$count] = $items['object'];
                $legalNorm['results'][$count]['structureNodes'] = $this->getStructureByLegalNorm(
                    $legalNorm['results'][$count]['structureNodes'],
                    $structure
                );
                $count += 1;
            }
            //unset($legalNorm['results']);
            $this->cacheInstance->set($cacheIdentifier, $legalNorm, array('callRestApi'));
        }

        return $legalNorm;
    }

    /**
     * @throws Exception
     */
    protected function filterLegalNormByNormScope(array $legalNorm): array
    {
        $normScope = [];
        foreach ($legalNorm['results'] as $id => $object) {
            $normScopeId = $object['object']['jurisNormScopes'][0]['id'];
            if (array_key_exists($normScopeId, $normScope)) {
                $newDate = new DateTime($object['object']['jurisPromulgationDate']);
                $oldDate = $normScope[$normScopeId]['date'];
                if ($newDate->getTimestamp() > $oldDate->getTimestamp()) {
                    unset($legalNorm['results'][$normScope[$normScopeId]['id']]);
                    $normScope[$normScopeId] = [
                        'id' => $id,
                        'date' => new DateTime($object['object']['jurisPromulgationDate']),
                    ];
                } else {
                    unset($legalNorm['results'][$id]);
                }
                $legalNorm['count'] -= 1;
            } else {
                $normScope[$normScopeId] = [
                    'id' => $id,
                    'date' => new DateTime($object['object']['jurisPromulgationDate']),
                ];
            }
        }
        $legalNorm['results'] = array_values($legalNorm['results']);

        return $legalNorm;
    }

    /**
     * Find the structure id and set the structure name
     *
     * @param array $structurNodes
     * @param array $structure
     * @return array
     */
    protected function getStructureByLegalNorm(array $structurNodes, array $structure): array
    {
        $result = array();
        foreach ($structurNodes as $structurNode) {
            foreach ($structure as $structureItem) {
                if ($structureItem['id'] == $structurNode['id']) {
                    $result[] = !empty($structureItem['structureText']) ? $structureItem['structureText'] : $structureItem['structureNumber'];
                }
            }
        }

        return $result;
    }

    /**
     * Finds the structure id of a legal norm and returns the legal norm
     *
     * @param integer $structureId
     * @param array $legalNorm
     * @return array
     */
    protected function getAllLegalNormByStructureId(int $structureId, array $legalNorm): array
    {
        $result = array();
        foreach ($legalNorm['results'] as $data) {
            if ($this->recursiveArraySearch($structureId, $data['object']['structureNodes']) !== false) {
                $result[$data['object']['id']] = $data['object'];
            }
        }

        return $result;
    }

    /**
     * Adds the structure to the single legal norm
     *
     * @param $legislatorId
     * @param array $legalNorm
     * @return array
     */
    public function getLegalNormWithStructure($legislatorId, array $legalNorm): array
    {
        $cacheIdentifier = md5(
            $legislatorId.'-'.$this->jsonEncode($legalNorm).'-'.__FUNCTION__
        );
        if ($this->cacheInstance->has($cacheIdentifier)) {
            $legalNorm = $this->cacheInstance->get($cacheIdentifier);
        } else {
            $structure = array();
            $filter = array(
                'legislatorId' => $legislatorId,
            );
            $result = $this->structure()->find($filter)->getJsonDecode();
            if ($result['count'] == 1) {
                $structure = $result['results'][0]['object'];
            }
            foreach ($legalNorm['structureNodes'] as $structureNodes) {
                foreach ($structure['structure']['subStructurNodes'] as $data) {
                    if ($data['id'] == $structureNodes['id']) {
                        $legalNorm['structure'] = $data;
                    }
                }
            }
            $legalNorm['name'] = $structure['name'];

            $this->cacheInstance->set($cacheIdentifier, $legalNorm, array('callRestApi'));
        }

        return $legalNorm;
    }
}