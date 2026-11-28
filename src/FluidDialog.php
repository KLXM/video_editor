<?php

namespace Klxm\VideoEditor;

use Klxm\Fluid\Extension\AsFluidDialog;
use Redaxo\Core\Filesystem\Url;
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\I18n;

/**
 * Anbindung an fluid (optional): In Medienfeldern mit Video öffnet „Video bearbeiten“ das Video im Medienpool. Ohne
 * fluid wird das Attribut nie gelesen. Vertrag siehe Klxm\Fluid\Extension\AsFluidDialog.
 */
#[AsFluidDialog('video_editor', targets: ['video'])]
final class FluidDialog
{
    /** @return array<string, mixed>|null null ohne Recht auf den Video-Editor */
    public static function config(User $user): ?array
    {
        if (!VideoEditorAddon::allowed($user)) {
            return null;
        }
        $addon = VideoEditorAddon::instance();

        return [
            'script' => $addon->getAssetsUrl('fluid-dialog.js') . '?v=' . (string) @filemtime($addon->getAssetsPath('fluid-dialog.js')),
            // wie VideoEditor::editUrlTemplate(), aber für den übergebenen Benutzer (auf der Website ist Core::getUser() leer)
            'url' => Url::backendPage('mediapool/media', ['file_name' => '__FILE__']),
            'actions' => [
                ['key' => 'edit', 'label' => I18n::rawMsg('video_editor_fluid_edit'), 'hint' => I18n::rawMsg('video_editor_fluid_edit_hint'), 'icon' => 'fa-solid fa-film'],
            ],
        ];
    }
}
