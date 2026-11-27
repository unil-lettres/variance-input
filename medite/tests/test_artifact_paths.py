"""Standard-library tests; no Flask, queue, mount or file mutation required."""

import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'app'))
from artifact_paths import ArtifactPaths


class ArtifactPathsTest(unittest.TestCase):
    def test_comparison_exports_keep_the_laravel_paths_and_urls(self):
        paths = ArtifactPaths()
        for suffix in ('.xml', '.html', '.xhtml'):
            self.assertEqual(Path('/app/storage_public/uploads/comparisons/17' + suffix),
                             paths.comparison_artifact(17, suffix))
            self.assertEqual('/storage/uploads/comparisons/17' + suffix, paths.comparison_url(17, suffix))

    def test_components_keep_the_nested_author_work_and_id(self):
        paths = ArtifactPaths()
        self.assertEqual(Path('/app/storage_public/uploads/author/work/comparisons/17'),
                         paths.component_mirror(Path('/app/uploads/author/work/comparisons/17')))

    def test_unrelated_relative_and_prefix_lookalike_paths_have_no_mirror(self):
        paths = ArtifactPaths()
        for directory in ('uploads/author/work', '/tmp/uploads/author/work', '/app/uploads-other/work'):
            with self.subTest(directory=directory):
                self.assertIsNone(paths.component_mirror(Path(directory)))

    def test_root_output_retains_its_existing_mapping(self):
        self.assertEqual(Path('/app/storage_public/uploads'),
                         ArtifactPaths().component_mirror(Path('/app/uploads')))


if __name__ == '__main__':
    unittest.main()
