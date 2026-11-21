<?php
/**
 * SMSTunnel for Uncanny Automator - the integration.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The "SMSTunnel" integration in Automator's recipe editor.
 */
class SMSTunnel_Uncanny_Automator_Integration extends \Uncanny_Automator\Integration {

    /**
     * Code, name and icon of the integration.
     */
    protected function setup() {
        $this->set_integration(SMSTunnel_Uncanny_Automator::INTEGRATION);
        $this->set_name('SMSTunnel');
        $this->set_icon_url(SMSTUNNEL_PLUGIN_URL . 'assets/images/icon.svg');
    }
}
