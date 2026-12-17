<?php

namespace App\Crm\ReportBuilder\Templates;

abstract class ReportTemplate
{
    abstract public function getName(): string;
    abstract public function getDescription(): string;
    abstract public function getDataSource(): string;
    abstract public function getConfig(): array;

    public function getIcon(): string
    {
        return 'chart-bar';
    }

    public function getCategory(): string
    {
        return 'general';
    }

    public function toArray(): array
    {
        return [
            'name' => $this->getName(),
            'description' => $this->getDescription(),
            'data_source' => $this->getDataSource(),
            'icon' => $this->getIcon(),
            'category' => $this->getCategory(),
            'config' => $this->getConfig(),
        ];
    }
}
