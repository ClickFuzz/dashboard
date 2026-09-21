<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutDataForSeoException extends RuntimeException
{
    private $category;
    private $retryable;

    public function __construct($category, $message, $retryable = false)
    {
        parent::__construct((string) $message);
        $this->category = (string) $category;
        $this->retryable = (bool) $retryable;
    }

    public function getCategory()
    {
        return $this->category;
    }

    public function isRetryable()
    {
        return $this->retryable;
    }
}
