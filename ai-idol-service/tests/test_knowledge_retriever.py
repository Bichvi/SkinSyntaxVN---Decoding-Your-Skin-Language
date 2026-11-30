"""knowledge_retriever must query Chroma in the same vector space the collection was built in."""
import unittest
from unittest.mock import MagicMock, patch

import numpy as np

from engines import knowledge_retriever


class RetrieveKnowledgeTests(unittest.TestCase):
    def _fakes(self, documents):
        model = MagicMock()
        model.encode.return_value = np.array([0.5, 2.0, -1.0])
        collection = MagicMock()
        collection.query.return_value = {"documents": [documents]}
        return model, collection

    def test_query_embedding_is_not_normalized(self):
        model, collection = self._fakes(["doc A", "doc B"])
        with patch.object(knowledge_retriever, "_get_embedding_model", return_value=model), \
                patch.object(knowledge_retriever, "_get_collection", return_value=collection):
            knowledge_retriever.retrieve_knowledge({"name": "Serum B5", "brand": "X"})
        _, kwargs = model.encode.call_args
        self.assertIs(kwargs.get("normalize_embeddings"), False)
        sent = collection.query.call_args.kwargs["query_embeddings"][0]
        self.assertEqual(sent, [0.5, 2.0, -1.0])

    def test_documents_are_joined_and_empty_ones_dropped(self):
        model, collection = self._fakes(["doc A", "", "doc C"])
        with patch.object(knowledge_retriever, "_get_embedding_model", return_value=model), \
                patch.object(knowledge_retriever, "_get_collection", return_value=collection):
            result = knowledge_retriever.retrieve_knowledge({"name": "Serum B5"})
        self.assertEqual(result, "doc A\n---\ndoc C")

    def test_chroma_failure_returns_empty_string(self):
        model, collection = self._fakes([])
        collection.query.side_effect = RuntimeError("chroma down")
        with patch.object(knowledge_retriever, "_get_embedding_model", return_value=model), \
                patch.object(knowledge_retriever, "_get_collection", return_value=collection):
            self.assertEqual(knowledge_retriever.retrieve_knowledge({"name": "Serum B5"}), "")


if __name__ == "__main__":
    unittest.main()
