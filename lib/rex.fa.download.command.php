<?php

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * console: load latest Font Awesome Free 7.x from GitHub and import it
 *
 * php bin/console fa_iconpicker:download [--activate]
 */
class rex_fa_download_command extends rex_console_command
{
    protected function configure(): void {
        $this
            ->setDescription('Loads the latest Font Awesome Free '.rex_fa_downloader::MAJOR_VERSION.'.x from GitHub and imports it')
            ->addOption('activate', null, InputOption::VALUE_NONE, 'Activate the package after import');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $io = $this->getStyle($input, $output);

        try {
            $release = rex_fa_downloader::getLatestRelease(false);
            $io->text('Latest release: '.$release['version']);

            if(rex_fa_downloader::isInstalled($release) && !$input->getOption('activate')) {
                $io->success('Font Awesome Free '.$release['version'].' is already installed.');
                return 0;
            }

            if(rex_fa_downloader::isInstalled($release)) {
                (new rex_fa_package('free', $release['version']))->setActive();
                $io->success('Font Awesome Free '.$release['version'].' is now the active package.');
                return 0;
            }

            $state = rex_fa_importer::importSync(rex_fa_downloader::download($release), (bool)$input->getOption('activate'));

            foreach($state['log'] ?? [] as $line) {
                $io->text(strip_tags((string)$line));
            }

            $io->success('Font Awesome Free '.$release['version'].' imported'.(!empty($state['activated']) ? ' and activated' : '').'.');
            return 0;
        } catch (Throwable $e) {
            $io->error($e->getMessage());
            return 1;
        }
    }
}
